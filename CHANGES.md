# Changes from the original server

Everything this repository changes compared with the original DDTank 4.1 server and client: gameplay changes,
new admin features, and the bugs I found while playing and asked Claude to fix. How to run the server is in
the [README](README.md).

## Gameplay changes

These are deliberate changes from the original game.

### Options on the admin site (Cấu hình)

Each one can be switched on or off on the admin site's **Cấu hình** page, and applies to the running server at
once.

| Option | What it does | Default |
|---|---|---|
| `StrengthenAlwaysSucceed` | Strengthening (cường hoá) always succeeds. | on |
| `ItemAdvanceAlwaysSucceed` | Đá tăng bậc always succeeds. | off |
| `WishBeadAlwaysSucceed` | Châu báu chúc phúc always succeeds. | off |
| `CardResetAlwaysMax` | Tẩy điểm thẻ bài always rolls the highest value. | off |
| `TexpNoDailyLimit` | No daily Tu luyện limit. | off |
| `FreeMatchCountsAsGuildWar` | Every free match, even played alone, counts as a guild war for quests and guild tasks. | off |
| `SkipCheckCode` | The anti-bot captcha ("pick the number") never shows. It used to appear now and then when starting a ranked match, moving items into the store or disbanding a guild. | off |
| `BotMatchIgnoreAimTime` | In matches against bots, the time spent aiming does not delay your next turn (bots never paid it). | off |

`MatchMoneyRate`, `MatchGoldRate`, `MatchExperienceRate`, and `MatchGiftTokenRate` (default x1, set on the webshop's GM page,
**Cấu hình server**) multiply the Xu, Vàng, experience, and Lễ kim awarded in battle. The controls save to `Server_Config`
and request a live game-property reload through GameAdmin.Web and Center. Rates have no x10 cap; they use the server's
32-bit integer range, and multiplied rewards saturate rather than overflow. Xu and Vàng rates apply to dungeon cards,
boxes shot, and monsters killed; the Lễ kim rate applies to PVP/PVE rewards, dungeon cards, battle boxes, and monster drops.

The game's lobby **Đặc sắc → Sự kiện** panel lists active GM-managed webshop events with their rewards and a claim
button. Event claims share the same once-per-account record with the webshop. Giftcode redemption has been removed
from the game and webshop. The GM page no longer has an events tab: events already in `Webshop_Event` can still be
claimed, new ones are added in the database.

The webshop GM page's **Nhiệm vụ** tab edits item rewards for existing quests and creates new quests by copying the
conditions of a compatible existing quest template. Saved changes reload the quest cache through the center server.
A reward list can hold male and female items together: the game shows and gives each character only the items of
its gender (and the items for both). Items ticked **Chọn lựa** are a choice: the player takes one of them.

The quest, quest-template and dungeon lists of the GM page have a filter box next to them: type part of a name or
an ID (accents and case ignored) and the list keeps only the matching entries.

GM dungeon drops are dealt like a deck: each board shuffles the configured items and gives each of its 21 cards a
different one, so with 21 or more items no item is on two cards (with fewer, the list repeats). A card awards its
item with the item's configured chance.

**Chép thưởng từ nhiệm vụ khác** copies every reward item of one quest (with its count, days, strengthen and compose
stats, and ticks) into the quest being edited or into the new quest. Nothing is saved until you press the save or
create button.

The webshop offers all 23 **badges (Huy hiệu)**. The client has pictures for every one, but in this game's data only
the recruit badge drops, so the webshop showed just that one.

**GM dungeon drops** (webshop GM page, **Rớt đồ phó bản**, table `Project_Player34.Webshop_Dungeon_Drop`): selected items
replace the default dungeon item drops, per dungeon and difficulty. Each card flip rolls the configured chances and
awards at most one matching item (unbound, permanent, not strengthened); unflipped cards and monsters do not grant
items automatically. With no GM drop configuration, the original dungeon drops remain. The game server re-reads the
table once a minute (`Game.Logic/DungeonDropMgr.cs`). The configured drops are listed grouped by dungeon, each
difficulty folded until clicked, with checkboxes (per item, difficulty, dungeon or all) to delete several at once.

### Accounts and new characters

- **Sign up with a username and a password only:** "Đăng ký nhanh" on the login page no longer asks for an
  email, a password confirmation or a captcha, and logs straight in after signing up.
- **"Người Chơi Cũ" (old player) on the character creation screen:** next to "Tân Thủ" (new player, as
  before). An old player's character skips the newbie guide and the newbie quests that unlock fight items
  (the "Tranh đoạt báu vật" chain: +2, 3 tia, +1, máy bay, +10% to +50% damage...). Those quests count as
  done, with their EXP, gold and gifts, so the character starts around level 4 (with the default EXP rate) with every fight item unlocked.
  In the original client the only visible button skipped the intro tutorial and nothing else.

### Battles and bots

- **Bot wait time set on the GM page:** `AutoBotWaitSeconds` (`Server_Config`, webshop GM page **Cấu hình server**,
  0 to 3600, default 0 = a bot joins right away) is how long a free PvP match looks for real players before falling
  back to a bot. Matchmaking runs every 5 seconds, so the wait rounds up to a multiple of 5. Saving it reloads the
  game and fighting servers. The original waited about 20 seconds.
- **How many bots:** in the PvP room, the host chooses with the **"Đấu với: N bot"** button how many bots
  (1-4) matchmaking falls back to.
- **The player always takes the first turn** against bots.
- **Bots have your full Attack** (the original gave them half). Attack slows turns (+1 delay per 10 Attack), so
  with half Attack a bot got about one extra turn every three of yours.
- **Every bot looks different:** random gender, outfit (hat, glasses, hair, makeup, clothes, face, costume,
  wings) and weapon, all from items the shops sell. Weapons are limited to ones that fire normal bombs (no
  freeze, fly or heal bombs), so the bot aims the same way. The original gave every bot the same look.
- **Win rate** is shown in battles (it was always 0%).

### Items and upgrades

- **One click uses everything:** card upgrades in the album use all the copies, drilling a hole uses all the
  matching Mũi khoan, and Tu luyện uses the whole stack of potions in the slot (the daily limit and the stat
  cap still apply).
- **Holes 5 and 6 go to level 5** with Mũi khoan cấp 5 (the client stopped at level 4).
- **Selling:** valuable equipment (+7 and higher) can be sold. The game still asks for confirmation.

## Game data on the LanCongTy server (not in this repository)

These are database changes made on the LanCongTy test server (December 2026), through the webshop GM page or
directly in MariaDB. They are **not** in the repository's database files: a fresh install does not have them. They
are listed here so the server's state can be rebuilt or checked.

**How equipment is ranked.** For each type (hat, glasses, hair, eyes, clothes, face decoration, bracelet, ring,
suit, necklace, wings, chat bubble, off-hand) the items are grouped by attack + defence + agility + luck. The highest
total is Top 1, the next Top 2, and so on; every item with that total is in the group. Weapons are ranked by damage,
then by that total. Weapon strengthen forms (the same weapon at +10/+12/+15) are left out, and
Legend - Stroublemaker (damage 310 but a stat total of only 520) is left out of the weapon ranking.

**Dungeon drops** (100%, every difficulty, one item per card):

| Dungeon | Drops |
|---|---|
| Huyệt Ma Kiến | Nước kinh nghiệm siêu cấp ×50, Mũi khoan cấp 1–5 ×999, Đá tăng bậc ×999, Linh Lộ Đơn ×500, Cỏ Thiên Diệp ×500, Đá năng lượng-Cao ×999, Tinh hoa vinh dự ×999, Code Gà Hành ×1 |
| Giải cứu gà con | all 29 S gems Lv5 |
| Lâu đài Gà, Bộ lạc Tà thần | Top 3 equipment |
| Pháo đài hắc ám, Đại chiến rồng | Top 2 equipment |
| Đấu trường gà, Vòng xoáy thời gian | Top 1 equipment |
| Đấu Trường Dũng Sĩ | Easy: the 82 dungeon card boxes ×9999; Normal: Nước tu luyện cấp 4 ×9999 |

Each equipment list holds, per type, one male and one female item, or two items with different names when the type
has no male/female items (only one when the group has only one). Weapons are the base form at +0: Băng Vương Côn
(Top 1), Cá Chép - Đội Vô Địch (Top 2), Thánh Kiếm Theia (Top 3). Every equipment list has 21 or more items, so a
21-card board shows 21 different items.

**New-player quests "Tân thủ chiến đấu 1–10"** (IDs 1591 down to 1582, levels 1–70), in the quest window's **[phụ]** (side quest) group, `QuestID` 1: the [Sự kiện] group holds about 30 open quests
at that level and the chain got lost far down its list. A chain: each quest needs one
battle of any kind and opens the next, so ten battles give a full Top 4 set (Top 3 for eyes, and for male face
decorations, which have no Top 4 item). Where a type has more than one item, the first two by ID (per gender) are a
choice of one. Items that can be strengthened come at +12, weapons in their +12 form; items that can be composed come
with 50 in each compose stat.

| Quest | Reward |
|---|---|
| 1 | Weapon, choose: LEGEND-MAKEUP or LEGEND-Rìu Thần (+12 form) |
| 2 | Off-hand, choose: Sách ma pháp or WOW-Khiên Chống Dịch |
| 3 | Clothes, choose |
| 4 | Hat, choose |
| 5 | Glasses, choose |
| 6 | Hair, choose |
| 7 | Eyes, choose |
| 8 | Face decoration, choose |
| 9 | Vòng Tay 13 Tuổi +9 ×2, Nhẫn 13 Tuổi +9 ×2, Dây Chuyền 10 Tuổi |
| 10 | Suit, choose: Vệ Thần Băng Giá or Nữ Hoàng Băng Giá; Cánh Huyền Diệu; Bong Bóng 10 Tuổi |

**Dũng Sĩ Chiến Đấu 1–6** (quests 5004–5009) had extra rewards added by mistake; they are back to their original
rewards (Cỏ Thiên Diệp, Đá Manh Hóa, Tinh hoa vinh dự).

**Accounts.** All test accounts and characters were deleted on 17 December 2026; a backup taken just before is on the
server as `~/backup-truoc-xoa-tai-khoan-20261217-143339.sql.gz`.

## Admin site

The original GameAdmin site (WebForms) runs again on .NET 8 (`GameAdmin.Web`), with these additions:

- **Cấu hình:** the game options above.
- **Thông báo:** add, edit and delete the server notices players see when they log in (the `Edictum_List`
  table), with start and end dates. Changes apply without a restart.
- **SendMail:** the last receiver is remembered; attached items default to permanent and fully composed.

## Bug fixes

### Game client (browser / Ruffle)

- **Music:** every room and map played the same track. Ruffle kept playing the previous track when the
  music stream was reused, so each track now gets its own stream.
- **Music volume:** the in-game music setting does nothing under Ruffle. The game page has its own
  volume slider (music and effects together), which the browser remembers.
- **Stutter before the battle rewards:** the reward screen took a snapshot of the map and used motion blur,
  both slow in Ruffle. The reward screen now shows over the live map, without the blur.
- **Cannot walk after being hit:** the map was broken where a shot landed, because of how Ruffle draws the
  crater edges. They are now masked with a method Ruffle renders correctly.
- **Drag and drop:** selling items and dragging them in the bag did nothing. Drop targets are now found
  with `hitTestPoint`, because Ruffle's `getObjectsUnderPoint` returns the wrong objects.
- **Vietnamese text:** characters with stacked diacritics were cut off ("Gà Sát Thủ" showed as "Gà Sát Th").
  Text in the game now uses the browser's fonts.
- **Blank texts:** alerts, tips, button labels and tooltips were empty because `language.txt` had lost its
  CRLF line endings. `.gitattributes` now keeps them.
- **Item tooltips** never appeared: the UI config was older than the game code. The missing piece is added
  by `deploy/patch-ui-config.py`.
- **Weapon tooltip** lost the strengthen bonus next to the damage ("60(+216)"); it shows again.
- **Loading time:** item and shop lists are parsed in time slices, instead of a fixed number per frame
  that added about 5 seconds to the loading screen.
- **Old client after an update:** browsers kept the client files from their cache; they now check for a new
  version on every load.
- **Disconnects** sent the player to `server_list.html`; they now go back to the login page.
- **Music could not be turned off:** the game silenced music by setting the stream's volume to 0, which Ruffle
  ignores, so "music off" in the settings (and the short pauses for boss boxes and scripted battle scenes) did
  nothing. The music stream is now closed and played again when music is turned back on.
- **Lag when shooting in the first turns of a battle:** the particle effects of a shot are very slow under Ruffle.
  They are now off by default (setting saved under a new key, so they start off once for every player); they can
  be turned on again in the game settings.
- **Mobile app 1.4.0:** the V key is now Z. While arranging the keys, three sliders size each group (arrows, BẮN F C X
  Z B, 1–8) from 60% to 180%; the arrows and 1–8 spread about their centre and stay on screen. The sizes are saved
  with the layout.
- **Mobile app 1.3.0, keys can be arranged:** "Sắp xếp vị trí phím" (⚙ menu, or the new *Bố trí phím* part of the
  settings) lets the player drag the keys: the arrows and the 1–8 keys move as groups (1–8 turn between a row and a
  column), BẮN, F, C, X, V and B move one by one. The layout is kept by the app, not the web page. Keys are 20% larger,
  1–8 now default to a row at the top center (they hid the dialogs' close button and the map at the top right), and
  the "Phím bấm" switch moved to the middle of the left edge (at the top it hid the wind or the 1–8 keys).
- **Mobile app 1.2.0, on-screen keys rearranged:** the 1–8 keys sat under the "Phím bấm" switch and the keys took
  half of a phone's height. The keys now scale with the screen height (then by the size setting), the arrows form a
  tight cross bottom left, F, C, X, V and B form an L around BẮN bottom right, and 1–8 sit top right, clear of the
  "Phím bấm" switch at the top center. In 1.2.1 the switch went back to the top center: at the top left it hid the
  wind in battle.
- **Game page blank after login (`playgame.aspx` error 500):** the page set its type as `text/html; charset=utf-8` in one
  value, which the ASP.NET compatibility layer rejects. The type and the character set are now set separately.
- **Ruffle stuck at the loading screen ("1/13", the bar filling to 100% again and again):** the client rebuilt
  for the particle setting above recompiled `SharedManager`, whose settings loader ended in `return` inside
  `try`/`catch` with a `finally`. The compiler turned that into code Flash Player accepts but Ruffle rejects
  (`VerifyError #1031: Scope depth is unbalanced`), so the game stopped right after loading `2.png` and the
  loading animation kept looping. The loader now calls `changed()` after the `try`/`catch`, without `finally`.

### Game server

- **Bot stuck at 0% loading** now and then: the game server handled the fight server's packets on several
  threads, so the "start loading" packet could arrive at the bot before the bot knew its own game. The bot's
  reply was dropped. Packets are now handled in order.
- **Pet manh hóa:** with "use all", the stones needed for the next level were used, but only one stone's
  exp was added. Every stone now counts. Upgrading with no stones no longer throws an error.
- **Random login failures ("connection failed"):** about 1 login in 256 failed because the client
  sometimes sends its encrypted login data one byte short. The server now accepts it.
- **Road wouldn't start on Linux:** data files were opened as `datas/` while the folder is `Datas/`.
  This works on Windows but not on Linux, where file names are case-sensitive.
- **Battle stuck at 91% loading:** the pet skill "Hơi Thở Băng Giá" uses a ball with no explosion set, so
  the client waited forever for a file that does not exist. Fixed in the ball list and in
  `Database/mariadb/fixes.sql`.
- **Pet auto-attack never happened** for most pets: the skill's damage was 0 in the data (34 skills) or tuned
  for a hidden division by 3. Every auto-attack skill now deals the % its description says, set in
  `Database/mariadb/fixes.sql`. The skill has to be equipped in one of the pet's 3 skill slots.
- **Server notices:** the start date was ignored, and deleting the last notice never took effect until a
  restart.
- **Game AI scripts** were rebuilt from the original `Game.Server.dll`, because the scripts in git didn't
  match the shipped server.
- **Dungeons stuck after the first mission ("0/1 ready"):** the lobby event panel had taken packet code 82,
  which is the client's "start the next mission" (`GameUserStartHandler`), so players never became ready for
  missions 2, 3, 4. The event panel now uses code 207 (`ePackageType.SPECIAL_EVENT`, server and client).
- **Balances wrapping negative:** with reward rates no longer capped, a big reward added to a big Xu, Vàng,
  Lễ kim or experience balance wrapped it to a negative number. The balances (and the experience rate
  scaling) now stop at the 32-bit maximum (`GamePlayer.AddCapped` / `ScaleCapped`).
- **Fighting server ignored `Server_Config`:** it never loaded the game properties, so battle rates did not
  apply to games it ran. It now loads them at start and reloads when the GM page saves (game server →
  fighting server packet `RELOAD_GAME_PROPERTIES = 90`).
- **Dungeon drop list in the room stayed old:** `/Request/*.xml` (e.g. `LoadPVEItems.xml`, rebuilt when the GM
  page saves dungeon drops) had no cache header, so browsers kept old lists. They are now revalidated on every
  load, and the drop list in the dungeon room re-reads `LoadPVEItems.xml` (at most every 10 s) when it is shown or
  the dungeon / difficulty changes, so GM changes show without reloading the game (`MapManager.refreshDungeonDrops`).
- **"Chưa làm mới được resource QuestList.xml":** after saving quest rewards or dungeon drops, the webshop asks
  Tank.Web to rebuild `QuestList.xml` / `LoadPVEItems.xml`, but those requests are only accepted from the admin
  addresses (`AdminIP`, which was `127.0.0.1`). The webshop runs in its own Docker container, so it was refused
  ("IP is not valid!"). `AdminIP` now also takes host names, resolved on each check since Docker can change the
  container's address, and is `127.0.0.1|webshop`.

### Database and hosting

- **Dungeon room showed the original drops again after every deploy:** the drop list in the room and the quest list
  come from `LoadPVEItems.xml` and `QuestList.xml`, which the server writes from the database. Those files live in the
  game image, so each build and upload put the repository's copies back. The web server now writes both from the
  database when it starts (retrying until the database is up), and no longer replaces them with an empty list when the
  database cannot be read. The webshop GM page's **Cấu hình server** tab also has a **Làm mới dữ liệu hiển thị của
  client** box: it shows when each file was last written and rebuilds them with a progress bar.
  The **Rớt đồ phó bản** tab has its own **Cập nhật lại toàn bộ item phó bản lên game** button for the drop list.
- **Database moved to MariaDB:** SQL Server needs about 2 GB of RAM and has no ARM build. The
  procedures were translated to MariaDB (see [Database](README.md#database)).
- **Old code, newer database:** some stored procedures in the original database expected different
  parameters than this code sends. They were patched before the translation to MariaDB.
- **Server menu (`quan_ly_server.cmd`):** item 3 asks each time for a normal build (only the services whose code
  changed) or a full build (every service's dll). Item 6 uploads, with no build and no restart, the files that
  work as soon as they are copied: the webshop, the client's and site's static files (swf, xml, pictures, css, js,
  html of `Source Flash/FlashSV1`, `Tank.Flash`, `GameAdmin`, also copied into the running game container) and the
  helper scripts. It compares each file with the server's copy, so it also sends files that item 3 skipped because
  they were already on GitHub. It lists the changed files that still need item 3, and never sends `Tank.Request`,
  whose XML files the game rewrites while it runs.
  Item 6 now compares with GitHub as it is when the item runs (a menu left open across a push listed pushed files as
  still needing a build) and leaves documentation (`.md`) out of that list.
- **Build stopped with `mv: ... Permission denied`** on Windows: moving a freshly built service into the build cache
  failed while a file in it was still open (antivirus scan, leftover build process), and that service was missing
  from the cache afterwards. The move is now retried, then done as a copy, and the old build is put back if it
  still fails; MSBuild no longer leaves background processes running.
- **Linux and the browser:** every server runs on .NET 8 on Linux. Tank.Web serves the site, the client's
  HTTP API and the art files, and passes the game socket through a WebSocket, because Ruffle cannot open raw
  TCP sockets.
- **Vietnamese spelling:** about 150 kinds of typo fixed in the server messages, the client text, the login page and
  the game data (items, quests, pet skills, maps, events), e.g. "sử lý" → "xử lý", "thàng công" → "thành công",
  "hổ trợ" → "hỗ trợ", "tỉ xuất" → "tỉ suất". The database text is fixed in `Database/mariadb/Project_Game34.data.sql`,
  and the client XMLs in Tank.Request carry the same text.
