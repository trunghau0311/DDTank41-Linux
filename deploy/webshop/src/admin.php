<?php
// GM tab of the webshop, login with the admin password (DDTANK_ADMIN_PASSWORD): the tools of the admin site
// (port 16201: game options, mail with items or money to any player, server notices) through api.php, and giftcodes.
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();

$msg = '';
$ok = false;
$isAdmin = !empty($_SESSION['admin']);
$created = false;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if (!check_csrf()) {
            $msg = 'Phiên làm việc đã hết hạn, hãy thử lại.';
        } elseif ($action === 'login') {
            $pass = cfg()['admin_pass'];
            if ($pass !== '' && hash_equals($pass, (string) ($_POST['password'] ?? ''))) {
                session_regenerate_id(true);
                $_SESSION['admin'] = $isAdmin = true;
                header('Location: admin.php');
                exit;
            }
            sleep(1);
            $msg = 'Sai mật khẩu.';
        } elseif ($action === 'logout') {
            unset($_SESSION['admin']);
            header('Location: admin.php');
            exit;
        } elseif ($isAdmin && $action === 'create') {
            [$ok, $msg] = create_giftcode();
            if ($ok) {
                $created = true;
                $_POST = [];  // created: empty form; on an error the form keeps what was typed
            }
        } elseif ($isAdmin && $action === 'delete') {
            $code = (string) ($_POST['code'] ?? '');
            db()->prepare("DELETE FROM Project_Player34.Webshop_Giftcode_Use WHERE Code = ?")->execute([$code]);
            db()->prepare("DELETE FROM Project_Player34.Webshop_Giftcode WHERE Code = ?")->execute([$code]);
            [$ok, $msg] = [true, "Đã xóa giftcode $code."];
            $_POST = [];
        }
    }
} catch (Throwable $e) {
    error_log('webshop admin: ' . $e);
    [$ok, $msg] = [false, 'Lỗi: ' . $e->getMessage()];
}

/** Items typed one per line: "TemplateID SốLượng [CườngHóa]". */
function create_giftcode(): array
{
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    if ($code === '') {
        $code = strtoupper(substr(bin2hex(random_bytes(8)), 0, 10));
    }
    if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
        return [false, 'Giftcode chỉ gồm chữ, số, - và _ (3-32 ký tự).'];
    }
    $items = [];
    foreach (preg_split('/\R/', (string) ($_POST['items'] ?? '')) as $line) {
        $f = preg_split('/[\s,:x]+/i', trim($line), -1, PREG_SPLIT_NO_EMPTY);
        if (!$f) {
            continue;
        }
        $item = get_sendable_item((int) $f[0]);
        if ($item === null) {
            return [false, 'Vật phẩm ID ' . (int) $f[0] . ' không có trong game (không shop, phó bản, nhiệm vụ... nào có), không dùng được.'];
        }
        $count = clamp_count($item, (int) ($f[1] ?? 1));
        $str = max(0, min(15, (int) ($f[2] ?? 0)));
        $items[] = (int) $item['TemplateID'] . ':' . $count . ':' . $str;
    }
    if (!$items) {
        return [false, 'Hãy nhập ít nhất 1 vật phẩm.'];
    }
    if (count($items) > 5) {
        return [false, 'Một thư chứa tối đa 5 vật phẩm.'];
    }
    $days = (int) ($_POST['days'] ?? 0);
    $expires = $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
    $st = db()->prepare("INSERT INTO Project_Player34.Webshop_Giftcode (Code, Items, MaxUses, ExpiresAt) VALUES (?, ?, ?, ?)");
    try {
        $st->execute([$code, implode(';', $items), max(0, (int) ($_POST['maxuses'] ?? 0)), $expires]);
    } catch (PDOException $e) {
        if ($e->errorInfo[1] === 1062) {
            return [false, "Giftcode $code đã có."];
        }
        throw $e;
    }
    return [true, "Đã tạo giftcode $code: " . item_names(parse_code_items(implode(';', $items)))];
}

$tab = (string) ($_GET['tab'] ?? 'config');
$tabs = ['config' => 'Cấu hình server', 'mail' => 'Gửi thư / vật phẩm', 'notice' => 'Thông báo', 'giftcode' => 'Giftcode'];
if (!isset($tabs[$tab])) {
    $tab = 'config';
}
page_head('Webshop - GM', 'gm');

if (!$isAdmin) {
    ?>
    <div class="box login">
        <h2>Đăng nhập GM</h2>
        <?php if ($msg) echo '<p class="msg err">' . h($msg) . '</p>'; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>Mật khẩu admin <input name="password" type="password" required autofocus autocomplete="current-password"></label>
            <button>Đăng nhập</button>
        </form>
    </div>
    <?php
    page_foot();
    exit;
}

$cats = [];
$codes = [];
try {
    $cats = categories();
    $codes = db()->query("SELECT * FROM Project_Player34.Webshop_Giftcode ORDER BY CreatedAt DESC")->fetchAll();
} catch (Throwable $e) {
    error_log('webshop admin: ' . $e);
    [$ok, $msg] = [false, 'Lỗi: ' . $e->getMessage()];
}
$catsJson = json_encode($cats, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
$options = [
    'CardResetAlwaysMax' => 'Tẩy điểm thẻ bài luôn ra chỉ số cao nhất',
    'TexpNoDailyLimit' => 'Tu luyện không giới hạn số lần mỗi ngày',
    'ItemAdvanceAlwaysSucceed' => 'Tăng bậc vật phẩm bằng Đá tăng bậc luôn thành công',
    'WishBeadAlwaysSucceed' => 'Dát vàng bằng Châu báu chúc phúc luôn thành công',
    'StrengthenAlwaysSucceed' => 'Cường hóa luôn thành công',
    'FreeMatchCountsAsGuildWar' => 'Mọi trận đấu tự do (kể cả chơi một mình) đều được tính là chiến hội cho nhiệm vụ và nhiệm vụ hội',
    'SkipCheckCode' => 'Không hiện mã xác nhận chống bot (chọn số) trong game',
    'BotMatchIgnoreAimTime' => 'Đấu với máy: thời gian ngắm bắn không làm chậm lượt tiếp theo',
];
?>
<div class="top">
    <h1>GM</h1>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="link">Đăng xuất GM</button></form>
</div>
<nav class="subtabs">
    <?php foreach ($tabs as $k => $label): ?>
        <a href="?tab=<?= $k ?>"<?= $k === $tab ? ' class="active"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($msg) echo '<p class="msg ' . ($ok ? 'ok' : 'err') . '">' . h($msg) . '</p>'; ?>

<?php if ($tab === 'config'): ?>
<div class="box">
    <h2>Cấu hình máy chủ game</h2>
    <p class="hint">Bật/tắt có hiệu lực ngay (máy chủ trung tâm nạp lại cấu hình).</p>
    <table class="options">
        <?php foreach ($options as $key => $label): ?>
            <tr><td class="check"><input type="checkbox" id="<?= $key ?>" class="gameOption" disabled></td>
                <td><label for="<?= $key ?>"><?= h($label) ?></label><span class="key"><?= $key ?></span></td></tr>
        <?php endforeach; ?>
    </table>
    <p class="msg" id="cfgMsg" hidden></p>
</div>
<div class="box">
    <h2>Danh sách vật phẩm của webshop</h2>
    <p class="hint">Webshop chỉ hiện và chỉ gửi vật phẩm có trong game: bán ở Shop / shop Guild, rơi ở phó bản, phần thưởng
        nhiệm vụ, hộp quà, sự kiện, hoạt động, quà đăng nhập... Vật phẩm không có nguồn nào (đồ chưa hoàn thiện, của phiên bản khác)
        có thể làm lỗi game nên bị ẩn. Sau khi sửa database game (thêm shop, phó bản...), bấm cập nhật.</p>
    <p id="itemStats" class="hint"></p>
    <button type="button" id="rebuildItems">Cập nhật danh sách vật phẩm</button>
</div>
<?php page_foot('
var cfgMsg = document.getElementById("cfgMsg"), itemStats = document.getElementById("itemStats");
function showStats() {
    api("item_stats", {}, true).then(function (r) {
        itemStats.textContent = r.error ? r.error : "Đang cho phép " + r.obtainable + " / " + r.total + " vật phẩm.";
    });
}
showStats();
document.getElementById("rebuildItems").onclick = function () {
    var btn = this; btn.disabled = true;
    api("rebuild_items", {}, true).then(function (r) {
        btn.disabled = false;
        say(cfgMsg, r.error || ("Đã cập nhật: " + r.count + " vật phẩm có trong game."), !r.error);
        showStats();
    });
};
api("options", {}, true).then(function (r) {
    if (r.error) { say(cfgMsg, r.error, false); return; }
    Object.keys(r.options).forEach(function (k) {
        var box = document.getElementById(k);
        if (box) { box.checked = !!r.options[k]; box.disabled = false; }
    });
});
document.querySelectorAll(".gameOption").forEach(function (box) {
    box.addEventListener("change", function () {
        var on = box.checked;
        box.disabled = true;
        api("option_set", { name: box.id, value: on }, true).then(function (r) {
            box.disabled = false;
            if (r.error || !r.saved) { box.checked = !on; say(cfgMsg, r.error || "Lưu thất bại!", false); }
            else say(cfgMsg, r.reloaded ? "Đã lưu và áp dụng cho máy chủ." : "Đã lưu. Không kết nối được máy chủ trung tâm: áp dụng khi khởi động lại máy chủ game.", true);
        });
    });
});
'); exit; endif; ?>

<?php if ($tab === 'mail'): ?>
<div class="box">
    <h2>Gửi thư cho người chơi</h2>
    <div class="row">
        <label>Tài khoản / tên nhân vật / ID <input id="mUser" autocomplete="off"></label>
        <button type="button" class="link" id="mCheck">Kiểm tra</button>
        <span id="mPlayer" class="hint"></span>
    </div>
    <label>Tiêu đề <input id="mTitle" class="wide" maxlength="200" placeholder="Email from Administrators!"></label>
    <label>Nội dung <textarea id="mContent" rows="2" maxlength="2000" placeholder="You got Items from Administrators!"></textarea></label>
    <h3>Vật phẩm đính kèm (tối đa 5) – chọn ở danh sách bên dưới</h3>
    <table class="mailItems">
        <thead><tr><th></th><th>Vật phẩm</th><th>SL</th><th>Hạn (ngày, 0=vĩnh viễn)</th><th>Cường hóa</th><th>Công</th><th>Thủ</th><th>Nhanh</th><th>May mắn</th><th>Khóa</th><th></th></tr></thead>
        <tbody id="mItems"><tr class="empty"><td colspan="11" class="hint">Chưa có vật phẩm: thư chỉ có chữ.</td></tr></tbody>
    </table>
    <button type="button" id="mSend">Gửi thư</button>
    <p class="msg" id="mMsg" hidden></p>
</div>
<div class="box">
    <h2>Gửi Xu / Vàng / Lễ kim</h2>
    <div class="row">
        <label>Tài khoản / tên nhân vật <input id="gUser"></label>
        <label>Xu <input id="gMoney" type="number" min="0" value="0"></label>
        <label>Vàng <input id="gGold" type="number" min="0" value="0"></label>
        <label>Lễ kim <input id="gGift" type="number" min="0" value="0"></label>
        <button type="button" id="gSend">Gửi</button>
    </div>
    <p class="msg" id="gMsg" hidden></p>
</div>
<div class="box"><h2>Chọn vật phẩm</h2><div id="picker"></div></div>
<?php page_foot('
var mItems = document.getElementById("mItems"), mMsg = document.getElementById("mMsg"), gMsg = document.getElementById("gMsg");
function num(v, max) { return el("input", { type: "number", value: v, min: 0, max: max, class: "n" }); }
function addMailItem(it) {
    var rows = mItems.querySelectorAll("tr.it");
    if (rows.length >= 5) { say(mMsg, "Một thư chứa tối đa 5 vật phẩm.", false); return; }
    var empty = mItems.querySelector(".empty"); if (empty) empty.remove();
    var f = { count: num(1, it.max), days: num(0, 3650), str: num(0, 15), atk: num(0, 50), def: num(0, 50), agi: num(0, 50), luck: num(0, 50) };
    f.count.min = 1;
    var bind = el("input", { type: "checkbox" });
    var tr = el("tr", { class: "it" }, [
        el("td", {}, [icon(it, "small")]),
        el("td", {}, [el("b", { text: it.name }), el("div", { class: "tid", text: "ID " + it.id + " · tối đa " + it.max + "/xấp" })]),
        el("td", {}, [f.count]), el("td", {}, [f.days]), el("td", {}, [f.str]), el("td", {}, [f.atk]),
        el("td", {}, [f.def]), el("td", {}, [f.agi]), el("td", {}, [f.luck]), el("td", {}, [bind]),
        el("td", {}, [el("button", { type: "button", class: "link", text: "Xóa", onclick: function () { tr.remove(); } })])]);
    tr.read = function () {
        var o = { id: it.id, bind: bind.checked };
        Object.keys(f).forEach(function (k) { o[k] = +f[k].value || 0; });
        return o;
    };
    mItems.appendChild(tr);
    say(mMsg, "Đã thêm " + it.name + ".", true);
}
document.getElementById("mCheck").onclick = function () {
    var out = document.getElementById("mPlayer");
    api("player", { user: document.getElementById("mUser").value }, true).then(function (r) {
        out.textContent = r.error ? r.error : "Nhân vật " + r.player.NickName + " (tài khoản " + r.player.UserName + ", ID " + r.player.UserID
            + ", cấp " + r.player.Grade + ") · " + r.player.Money + " Xu · " + r.player.Gold + " Vàng · " + r.player.GiftToken + " Lễ kim";
    });
};
document.getElementById("mSend").onclick = function () {
    var btn = this, items = [];
    mItems.querySelectorAll("tr.it").forEach(function (tr) { items.push(tr.read()); });
    btn.disabled = true;
    api("sendmail", { user: document.getElementById("mUser").value, title: document.getElementById("mTitle").value,
        content: document.getElementById("mContent").value, items: items }, true).then(function (r) {
        btn.disabled = false;
        say(mMsg, r.ok || r.error, !!r.ok);
    });
};
document.getElementById("gSend").onclick = function () {
    var btn = this;
    btn.disabled = true;
    api("sendmoney", { user: document.getElementById("gUser").value, money: +document.getElementById("gMoney").value,
        gold: +document.getElementById("gGold").value, gift: +document.getElementById("gGift").value }, true).then(function (r) {
        btn.disabled = false;
        say(gMsg, r.ok || r.error, !!r.ok);
    });
};
itemBrowser(document.getElementById("picker"), { cats: ' . $catsJson . ', onPick: addMailItem });
'); exit; endif; ?>

<?php if ($tab === 'notice'): ?>
<div class="box">
    <h2>Thông báo máy chủ</h2>
    <p class="hint">Hiện ra khi người chơi đăng nhập, từ ngày bắt đầu đến hết ngày trước ngày kết thúc.
        Người chơi đang trong game sẽ thấy thay đổi ở lần đăng nhập sau.</p>
    <p class="msg" id="nMsg" hidden></p>
    <div id="notices"></div>
    <button type="button" id="nAdd">Thêm thông báo</button>
</div>
<?php page_foot('
var list = document.getElementById("notices"), nMsg = document.getElementById("nMsg");
function day(addYears) { var d = new Date(); d.setFullYear(d.getFullYear() + (addYears || 0)); return d.toISOString().substring(0, 10); }
function done(r, what, status) {
    if (r.error || !r.saved) { say(status, r.error || what + " thất bại!", false); return false; }
    say(status, r.reloaded ? "Đã " + what.toLowerCase() + "." : "Đã " + what.toLowerCase() + ". Không kết nối được máy chủ trung tâm: áp dụng khi khởi động lại máy chủ game.", true);
    return true;
}
function addBox(n) {
    var title = el("input", { class: "wide", maxlength: 200, value: n.Title || "" });
    var text = el("textarea", { rows: 5 }); text.value = n.Text || "";
    var begin = el("input", { type: "date", value: n.BeginDate }), end = el("input", { type: "date", value: n.EndDate });
    var status = el("p", { class: "msg", hidden: true });
    var box = el("div", { class: "notice" }, [
        el("div", { class: "tid", text: n.ID ? "ID " + n.ID : "Mới" }),
        el("label", {}, ["Tiêu đề ", title]), el("label", {}, ["Nội dung ", text]),
        el("div", { class: "row" }, [el("label", {}, ["Bắt đầu ", begin]), el("label", {}, ["Kết thúc ", end])]),
        el("button", { type: "button", text: "Lưu", onclick: function () {
            var data = { ID: n.ID || 0, Title: title.value, Text: text.value, BeginDate: begin.value, EndDate: end.value };
            if (!data.Title || !data.BeginDate || !data.EndDate) { say(status, "Cần tiêu đề, ngày bắt đầu và ngày kết thúc.", false); return; }
            api("notice_save", data, true).then(function (r) { if (done(r, "Lưu", status) && !n.ID) load(); });
        } }), " ",
        el("button", { type: "button", class: "link", text: "Xóa", onclick: function () {
            if (!n.ID) { box.remove(); return; }
            if (!confirm("Xóa thông báo \"" + title.value + "\"?")) return;
            api("notice_delete", { ID: n.ID }, true).then(function (r) { if (done(r, "Xóa", nMsg)) box.remove(); });
        } }), status]);
    list.appendChild(box);
}
function load() {
    api("notices", {}, true).then(function (r) {
        list.innerHTML = "";
        if (r.error) { say(nMsg, r.error, false); return; }
        if (!r.notices.length) say(nMsg, "Chưa có thông báo nào.", true);
        r.notices.forEach(addBox);
    });
}
document.getElementById("nAdd").onclick = function () { addBox({ ID: 0, BeginDate: day(), EndDate: day(1) }); };
load();
'); exit; endif; ?>

<div class="box">
    <h2>Tạo giftcode</h2>
    <form method="post" action="?tab=giftcode" id="gcForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label>Mã (để trống = tạo ngẫu nhiên) <input name="code" maxlength="32" value="<?= h($_POST['code'] ?? '') ?>"></label>
        <label>Vật phẩm, mỗi dòng: <code>ID SốLượng [CườngHóa]</code> (tối đa 5 dòng) – bấm vật phẩm ở danh sách bên dưới để thêm
            <textarea name="items" id="gcItems" rows="5" placeholder="11025 10&#10;7015 1 12"><?= h($_POST['items'] ?? '') ?></textarea></label>
        <div class="row">
            <label>Số lượt dùng tối đa (0 = không giới hạn) <input type="number" name="maxuses" value="<?= (int) ($_POST['maxuses'] ?? 0) ?>" min="0"></label>
            <label>Hết hạn sau số ngày (0 = không hết hạn) <input type="number" name="days" value="<?= (int) ($_POST['days'] ?? 0) ?>" min="0"></label>
        </div>
        <button>Tạo</button>
    </form>
    <p class="hint">Mỗi tài khoản chỉ dùng 1 giftcode 1 lần.</p>
    <p class="msg" id="gcMsg" hidden></p>
</div>

<div class="box"><h2>Chọn vật phẩm</h2><div id="picker"></div></div>

<div class="box">
    <h2>Danh sách giftcode</h2>
    <table>
        <tr><th>Mã</th><th>Vật phẩm</th><th>Đã dùng</th><th>Hết hạn</th><th></th></tr>
        <?php foreach ($codes as $gc): ?>
            <tr>
                <td><b><?= h($gc['Code']) ?></b></td>
                <td><?= h(item_names(parse_code_items($gc['Items']))) ?></td>
                <td><?= (int) $gc['Used'] ?> / <?= (int) $gc['MaxUses'] > 0 ? (int) $gc['MaxUses'] : '∞' ?></td>
                <td><?= $gc['ExpiresAt'] ? h($gc['ExpiresAt']) : 'Không' ?></td>
                <td><form method="post" action="?tab=giftcode" onsubmit="return confirm('Xóa giftcode <?= h($gc['Code']) ?>?')"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="code" value="<?= h($gc['Code']) ?>">
                    <button class="link">Xóa</button></form></td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php
page_foot('
var gcItems = document.getElementById("gcItems"), gcMsg = document.getElementById("gcMsg");
// Draft of the form kept in the browser: a reload, another tab or a failed create does not lose what was typed.
var gcForm = document.getElementById("gcForm"), gcKey = "webshop-giftcode-draft";
var gcFields = ["code", "items", "maxuses", "days"];
function gcSave() {
    var d = {}; gcFields.forEach(function (n) { d[n] = gcForm.elements[n].value; });
    localStorage.setItem(gcKey, JSON.stringify(d));
}
if (' . ($created ? 'true' : 'false') . ') localStorage.removeItem(gcKey);
else if (gcItems.value.trim() === "") {
    try {
        var d = JSON.parse(localStorage.getItem(gcKey) || "{}");
        gcFields.forEach(function (n) { if (d[n] !== undefined && d[n] !== "") gcForm.elements[n].value = d[n]; });
    } catch (e) { }
}
gcForm.addEventListener("input", gcSave);
itemBrowser(document.getElementById("picker"), { cats: ' . $catsJson . ', onPick: function (it) {
    var lines = gcItems.value.split(/\r?\n/).filter(function (l) { return l.trim() !== ""; });
    if (lines.length >= 5) { say(gcMsg, "Giftcode chứa tối đa 5 vật phẩm.", false); return; }
    lines.push(it.id + " 1");
    gcItems.value = lines.join("\n");
    gcSave();
    say(gcMsg, "Đã thêm " + it.name + " (ID " + it.id + ", tối đa " + it.max + "/xấp): sửa số lượng trong ô Vật phẩm.", true);
} });
');
