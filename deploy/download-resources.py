#!/usr/bin/env python3
"""
Downloads the game's art/sound files straight from the resource CDN (default http://gunny.vcdn.vn/)
into a cache folder, without needing the database or Tank.Web running.

File names are worked out the same way as prefetch-resources.py (it reuses its path rules), but the
game data is read from the SQL dumps in Database/mariadb/ instead of a live database.

Files already downloaded are skipped, and 404s are remembered in .prefetch-missing.txt, so you can
stop it and run it again.

Usage: python deploy/download-resources.py [--out DIR] [--cdn URL] [--jobs 4] [--delay 0.1] [--dry-run]
Default --out: deploy/docker/data/resource-cache (what the Docker setup serves from).
"""
import argparse
import concurrent.futures
import importlib.util
import os
import re
import sys
import threading
import time
import urllib.error
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
DUMP = os.path.join(ROOT, "Database", "mariadb", "Project_Game34.data.sql")

spec = importlib.util.spec_from_file_location("prefetch", os.path.join(HERE, "prefetch-resources.py"))
prefetch = importlib.util.module_from_spec(spec)
spec.loader.exec_module(prefetch)

WANTED = {"Shop_Goods", "Ball", "Game_Map", "Pve_Info", "NPC_Info", "Pet_Template_Info",
          "Pet_Skill_Info", "Pet_Skill_Element_Info", "Achievement"}
HEADER = re.compile(r"INSERT INTO `(\w+)` \(([^)]*)\) VALUES\s*", re.S)


def parse_values(text, pos):
    """Parses (..),(..),...; starting at pos. Returns (rows, end position)."""
    rows, n = [], len(text)
    while pos < n:
        while text[pos] in " \r\n\t,":
            pos += 1
        if text[pos] == ";":
            return rows, pos + 1
        assert text[pos] == "(", f"unexpected {text[pos:pos + 40]!r}"
        pos += 1
        row = []
        while True:
            while text[pos] in " \r\n\t":
                pos += 1
            if text[pos] == "'":
                pos += 1
                buf = []
                while True:
                    c = text[pos]
                    if c == "\\":
                        nxt = text[pos + 1]
                        buf.append({"n": "\n", "r": "\r", "t": "\t", "0": "\0"}.get(nxt, nxt))
                        pos += 2
                    elif c == "'":
                        if text[pos + 1] == "'":
                            buf.append("'")
                            pos += 2
                        else:
                            pos += 1
                            break
                    else:
                        buf.append(c)
                        pos += 1
                row.append("".join(buf))
            else:
                m = re.compile(r"[^,)]*").match(text, pos)
                tok = m.group(0).strip()
                row.append(None if tok.upper() == "NULL" else tok)
                pos = m.end()
            while text[pos] in " \r\n\t":
                pos += 1
            if text[pos] == ",":
                pos += 1
            elif text[pos] == ")":
                pos += 1
                break
        rows.append(row)
    return rows, pos


def load_tables():
    with open(DUMP, encoding="utf-8", errors="replace") as f:
        text = f.read()
    tables = {}
    pos = 0
    while True:
        m = HEADER.search(text, pos)
        if not m:
            break
        name = m.group(1)
        cols = [c.strip(" `") for c in m.group(2).split(",")]
        rows, pos = parse_values(text, m.end())
        if name in WANTED:
            tables.setdefault(name, []).extend(dict(zip(cols, r)) for r in rows)
    return tables


def s(v):
    return "" if v is None else str(v).strip()


def candidates(t):
    paths = set()
    for r in t.get("Shop_Goods", []):
        if s(r.get("Pic")):
            paths.update(prefetch.item_paths(int(s(r["CategoryID"]) or 0), s(r["Pic"]), int(s(r.get("NeedSex")) or 0)))
    for cat in prefetch.SEXED:
        for sx in ("m", "f"):
            for n in prefetch.LAYERS:
                if cat == 3:
                    paths.update(f"image/equip/{sx}/hair/default/{n}/{p}/{f}" for p in "ab" for f in ("show.png", "game.png"))
                else:
                    paths.update(f"image/equip/{sx}/{prefetch.TYPES[cat]}/default/{n}/{f}" for f in ("show.png", "game.png"))

    for r in t.get("Ball", []):
        bid, blast, crater = s(r["ID"]), s(r.get("BombPartical")), s(r.get("Crater"))
        paths.add(f"image/bomb/bullet/bullet{bid}.swf")
        paths.add(f"image/bomb/blastout/blastout{bid}.swf")
        if blast:
            paths.add(f"image/bomb/blastout/blastout{blast}.swf")
        if crater and crater != "0":
            paths.update(f"image/bomb/crater/{crater}/{f}" for f in ("crater.png", "craterbrink.png"))

    music = set()
    for r in t.get("Game_Map", []):
        paths.update(prefetch.map_paths(s(r["ID"]), s(r.get("ForePic")), s(r.get("BackPic")), s(r.get("DeadPic"))))
        music.update(m for m in re.split(r"[,|]", s(r.get("BackMusic"))) if m.strip().isdigit())
    for r in t.get("Pve_Info", []):
        if s(r.get("Pic")):
            paths.update(prefetch.map_paths(s(r["Pic"]), "", "", ""))
    try:
        with open(prefetch.CONFIG_XML, encoding="utf-8") as f:
            m = re.search(r'<MUSIC_LIST value="([^"]*)"', f.read())
            if m:
                music.update(x.strip() for x in m.group(1).split(",") if x.strip())
    except OSError:
        pass
    paths.update(f"sound/{m.strip()}.flv" for m in music)

    for r in t.get("NPC_Info", []):
        if s(r.get("ResourcesPath")).lower().startswith("image/"):
            paths.add(s(r["ResourcesPath"]))
    for r in t.get("Pet_Template_Info", []):
        pic, asset = s(r.get("Pic")), s(r.get("GameAssetUrl"))
        if pic:
            paths.update([f"image/pet/{pic}.png", f"image/pet/{pic}/icon.png"])
        if asset:
            paths.update([f"image/game/pet/{asset}.swf", f"image/gameasset/{asset}.swf"])
    for table in ("Pet_Skill_Info", "Pet_Skill_Element_Info"):
        for r in t.get(table, []):
            pic, effect = s(r.get("Pic")), s(r.get("EffectPic"))
            if pic and pic != "-1":
                paths.add(f"image/petskill/{pic}/icon.png")
            if effect:
                paths.add(f"image/skilleffect/{effect}.swf")
    for r in t.get("Achievement", []):
        if s(r.get("PicID")):
            paths.add(f"image/effort/{s(r['PicID'])}/icon.png")

    for dirpath, _, files in os.walk(prefetch.SCRIPTS):
        for name in files:
            if name.endswith(".cs"):
                with open(os.path.join(dirpath, name), encoding="utf-8", errors="replace") as f:
                    paths.update(re.findall(r'AddLoadingFile\(\s*\d+\s*,\s*"(image/[^"]+)"', f.read()))

    paths.update(f"image/skilleffect/effect{n:03d}.swf" for n in range(1, 201))
    paths.update(f"image/equip/effects/specialeffect/effect_{n}.png" for n in range(1, 31))
    paths.update(f"image/equip/effects/state/{x}/{n}/show{k}.png" for x in "mf" for n in range(1, 21) for k in (1, 2, 3))
    paths.update(f"image/equip/{kind}/{n}.swf" for kind in ("circlelight", "sinplelight") for n in range(1, 21))
    for map_id in list(range(1, 1501)) + list(range(10000, 10021)):
        paths.update(f"image/map/{map_id}/{f}" for f in ("icon.png", "samll_map.png", "show1.jpg"))
    paths.update(f"sound/{n:03d}.flv" for n in range(1, 201))
    return sorted(p.lower() for p in paths)


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ap.add_argument("--out", default=os.path.join(HERE, "docker", "data", "resource-cache"))
    ap.add_argument("--cdn", default="http://gunny.vcdn.vn/")
    ap.add_argument("--jobs", type=int, default=4, help="parallel downloads (be gentle with the CDN)")
    ap.add_argument("--delay", type=float, default=0.1, help="seconds each worker waits between requests")
    ap.add_argument("--dry-run", action="store_true", help="only count what would be downloaded")
    ap.add_argument("--retry-missing", action="store_true", help="also retry names that were 404 before")
    args = ap.parse_args()

    out = os.path.abspath(args.out)
    missing_file = os.path.join(out, ".prefetch-missing.txt")
    cdn = args.cdn.rstrip("/") + "/"

    tables = load_tables()
    print("tables read from dump: " + ", ".join(f"{k} {len(v)}" for k, v in sorted(tables.items())))
    paths = candidates(tables)

    missing = set()
    if os.path.exists(missing_file) and not args.retry_missing:
        with open(missing_file, encoding="utf-8") as f:
            missing = {line.strip() for line in f if line.strip()}
    todo = [p for p in paths if p not in missing and not os.path.exists(os.path.join(out, *p.split("/")))]
    print(f"{len(paths)} candidate files: {len(paths) - len(todo)} already downloaded or known missing, {len(todo)} to try")
    print(f"saving to {out}")
    if args.dry_run or not todo:
        return
    os.makedirs(out, exist_ok=True)

    lock = threading.Lock()
    stats = {"ok": 0, "missing": 0, "error": 0, "bytes": 0}
    new_missing = []
    started = time.time()

    def fetch(path):
        url = cdn + urllib.request.quote(path)
        dest = os.path.join(out, *path.split("/"))
        for attempt in range(5):
            if args.delay:
                time.sleep(args.delay)
            try:
                req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0"})
                with urllib.request.urlopen(req, timeout=120) as r:
                    data = r.read()
                    expected = r.headers.get("Content-Length")
                if expected and int(expected) != len(data):
                    raise OSError("short read")
                os.makedirs(os.path.dirname(dest), exist_ok=True)
                tmp = dest + ".part"
                with open(tmp, "wb") as f:
                    f.write(data)
                os.replace(tmp, dest)
                with lock:
                    stats["ok"] += 1
                    stats["bytes"] += len(data)
                return
            except urllib.error.HTTPError as e:
                if e.code in (403, 404):
                    with lock:
                        stats["missing"] += 1
                        new_missing.append(path)
                    return
                retry = e.code == 429 or e.code >= 500
            except (urllib.error.URLError, OSError):
                retry = True
            if not retry:
                break
            time.sleep(min(60, 5 * 2 ** attempt))
        with lock:
            stats["error"] += 1

    def flush_missing():
        with lock:
            batch, new_missing[:] = list(new_missing), []
        if batch:
            with open(missing_file, "a", encoding="utf-8") as f:
                f.writelines(p + "\n" for p in batch)

    done = 0
    try:
        with concurrent.futures.ThreadPoolExecutor(max_workers=args.jobs) as pool:
            for _ in pool.map(fetch, todo):
                done += 1
                if done % 200 == 0 or done == len(todo):
                    rate = done / max(time.time() - started, 0.001)
                    print(f"  {done}/{len(todo)}  downloaded {stats['ok']} ({stats['bytes'] / 1e6:.1f} MB), "
                          f"not on CDN {stats['missing']}, errors {stats['error']}  [{rate:.1f}/s]", flush=True)
                    flush_missing()
    finally:
        flush_missing()
    if stats["error"]:
        print(f"{stats['error']} downloads failed (network/server errors): run again to retry them", file=sys.stderr)


if __name__ == "__main__":
    main()
