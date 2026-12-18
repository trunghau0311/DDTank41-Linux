<?php
// GM tab of the webshop, login with the admin password (DDTANK_ADMIN_PASSWORD): the tools of the admin site
// (port 16201: game options, mail with items or money to any player, server notices) through api.php.
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();

$msg = '';
$ok = false;
$isAdmin = !empty($_SESSION['admin']);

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
        } elseif ($isAdmin && $action === 'drop_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), fn(int $id) => $id > 0)));
            if (!$ids) {
                $msg = 'Chưa chọn vật phẩm rớt nào để xóa.';
            } else {
                $st = db()->prepare("DELETE FROM Project_Player34.Webshop_Dungeon_Drop WHERE ID IN ("
                    . implode(',', array_fill(0, count($ids), '?')) . ")");
                $st->execute($ids);
                [$resourceOk, $resourceWarning] = rebuild_request_resource('LoadPVEItems');
                $msg = 'Đã xóa ' . $st->rowCount() . ' vật phẩm rớt.';
                if (!$resourceOk) {
                    $msg .= ' ' . $resourceWarning;
                }
                $ok = true;
            }
        }
    }
} catch (Throwable $e) {
    error_log('webshop admin: ' . $e);
    [$ok, $msg] = [false, 'Lỗi: ' . $e->getMessage()];
}

$tab = (string) ($_GET['tab'] ?? 'config');
$tabs = ['config' => 'Cấu hình server', 'mail' => 'Gửi thư / vật phẩm', 'notice' => 'Thông báo', 'quest' => 'Nhiệm vụ', 'drop' => 'Rớt đồ phó bản'];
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
try {
    $cats = categories();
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
    <h2>Hệ số Xu / Vàng / Kinh nghiệm / Lễ kim từ trận đấu</h2>
    <p class="hint">Nhân phần thưởng Xu, Vàng, Kinh nghiệm và Lễ kim trong trận (x1 = như gốc, không còn trần x10; tối đa theo số nguyên máy chủ).
        Có hiệu lực ngay; trận đang đánh dở áp dụng từ trận sau.</p>
    <div class="row">
        <label>Xu x <input type="number" id="MatchMoneyRate" class="gameRate" min="1" max="2147483647" value="1" disabled></label>
        <label>Vàng x <input type="number" id="MatchGoldRate" class="gameRate" min="1" max="2147483647" value="1" disabled></label>
        <label>Kinh nghiệm x <input type="number" id="MatchExperienceRate" class="gameRate" min="1" max="2147483647" value="1" disabled></label>
        <label>Lễ kim x <input type="number" id="MatchGiftTokenRate" class="gameRate" min="1" max="2147483647" value="1" disabled></label>
        <button type="button" id="rateSave" disabled>Lưu hệ số</button>
    </div>
    <p class="msg" id="rateMsg" hidden></p>
</div>
<div class="box">
    <h2>Thời gian chờ gặp bot (trận tự do)</h2>
    <p class="hint">Số giây một trận tự do tìm đối thủ là người chơi trước khi bot vào đánh (0 = gặp bot ngay, tối đa 3600).
        Máy chủ ghép trận mỗi 5 giây nên thời gian thực tế làm tròn lên bội số của 5. Có hiệu lực ngay cho các lượt tìm trận.</p>
    <div class="row">
        <label>Chờ <input type="number" id="AutoBotWaitSeconds" class="gameSetting" min="0" max="3600" value="0" disabled> giây</label>
        <button type="button" id="botSave" disabled>Lưu</button>
    </div>
    <p class="msg" id="botMsg" hidden></p>
</div>
<div class="box">
    <h2>Danh sách vật phẩm của webshop</h2>
    <p class="hint">Webshop chỉ hiện và chỉ gửi vật phẩm có trong game: bán ở Shop / shop Guild, rơi ở phó bản, phần thưởng
        nhiệm vụ, hộp quà, sự kiện, hoạt động, quà đăng nhập... Vật phẩm không có nguồn nào (đồ chưa hoàn thiện, của phiên bản khác)
        có thể làm lỗi game nên bị ẩn. Sau khi sửa database game (thêm shop, phó bản...), bấm cập nhật.</p>
    <p id="itemStats" class="hint"></p>
    <button type="button" id="rebuildItems">Cập nhật danh sách vật phẩm</button>
</div>
<div class="box">
    <h2>Làm mới dữ liệu hiển thị của client</h2>
    <p class="hint">Icon đồ rớt trong phòng phó bản và danh sách nhiệm vụ được client đọc từ file XML do máy chủ tạo từ database.
        Các file này được tạo lại khi lưu ở tab Nhiệm vụ / Rớt đồ phó bản và mỗi lần máy chủ game khởi động (sau build).
        Nếu giờ cập nhật dưới đây cũ hơn lần sửa gần nhất (phòng phó bản vẫn hiện đồ rớt cũ), bấm làm mới; người chơi tải lại trang (F5).</p>
    <table class="options" id="resTable"></table>
    <progress id="resProgress" value="0" max="1" hidden></progress> <span id="resStep" class="hint"></span>
    <p><button type="button" id="resRebuild" disabled>Làm mới tất cả</button></p>
    <p class="msg" id="resMsg" hidden></p>
</div>
<?php page_foot('
var resTable = document.getElementById("resTable"), resProgress = document.getElementById("resProgress");
var resStep = document.getElementById("resStep"), resRebuild = document.getElementById("resRebuild"), resMsg = document.getElementById("resMsg");
var resList = [];
function resShow() {
    return api("resource_status", {}, true).then(function (r) {
        if (r.error) { say(resMsg, r.error, false); return; }
        resList = r.list;
        resTable.innerHTML = "";
        resList.forEach(function (f) {
            f.cell = el("td", { class: "hint", text: f.modified ? "cập nhật lúc " + f.modified : "chưa có file" });
            resTable.appendChild(el("tr", {}, [el("td", { text: f.label + " (" + f.name + ".xml)" }), f.cell]));
        });
        resRebuild.disabled = false;
    });
}
resShow();
resRebuild.onclick = function () {
    resRebuild.disabled = true;
    resProgress.hidden = false; resProgress.max = resList.length; resProgress.value = 0;
    var failed = [];
    var chain = Promise.resolve();
    resList.forEach(function (f, i) {
        chain = chain.then(function () {
            resStep.textContent = (i + 1) + "/" + resList.length + ": đang làm mới " + f.name + ".xml...";
            f.cell.textContent = "đang làm mới...";
            return api("resource_rebuild", { name: f.name }, true).then(function (r) {
                resProgress.value = i + 1;
                if (r.error) { failed.push(f.name); f.cell.textContent = "LỖI: " + r.error; }
                else f.cell.textContent = "xong";
            });
        });
    });
    chain.then(function () {
        resStep.textContent = resList.length + "/" + resList.length + " xong.";
        say(resMsg, failed.length ? "Lỗi: " + failed.join(", ") : "Đã làm mới xong. Người chơi tải lại trang (F5) để thấy.", !failed.length);
        return resShow();
    });
};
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
var rateBoxes = document.querySelectorAll(".gameRate"), rateSave = document.getElementById("rateSave"), rateMsg = document.getElementById("rateMsg");
var botBox = document.getElementById("AutoBotWaitSeconds"), botSave = document.getElementById("botSave"), botMsg = document.getElementById("botMsg");
api("rates", {}, true).then(function (r) {
    if (r.error) { say(rateMsg, r.error, false); say(botMsg, r.error, false); return; }
    rateBoxes.forEach(function (b) { if (r.rates[b.id]) b.value = r.rates[b.id]; b.disabled = false; });
    rateSave.disabled = false;
    if (r.rates.AutoBotWaitSeconds != null) {
        botBox.value = r.rates.AutoBotWaitSeconds; botBox.disabled = false; botSave.disabled = false;
    } else {
        say(botMsg, "Máy chủ game chưa cập nhật bản hỗ trợ cài đặt này.", false);
    }
});
botSave.onclick = function () {
    botSave.disabled = true;
    var seconds = Math.max(0, Math.min(3600, Math.round(+botBox.value || 0)));
    botBox.value = seconds;
    api("rate_set", { name: "AutoBotWaitSeconds", value: seconds }, true).then(function (r) {
        botSave.disabled = false;
        if (r.error || !r.saved) say(botMsg, r.error || "Lưu thất bại!", false);
        else say(botMsg, r.reloaded ? "Đã lưu và áp dụng cho máy chủ."
            : "Đã lưu. Không kết nối được máy chủ trung tâm: áp dụng khi khởi động lại máy chủ game.", true);
    });
};
rateSave.onclick = function () {
    rateSave.disabled = true;
    var jobs = Array.prototype.map.call(rateBoxes, function (b) {
        return api("rate_set", { name: b.id, value: Math.max(1, Math.min(2147483647, Math.round(+b.value || 1))) }, true);
    });
    Promise.all(jobs).then(function (rs) {
        rateSave.disabled = false;
        var bad = rs.filter(function (r) { return r.error || !r.saved; })[0];
        if (bad) say(rateMsg, bad.error || "Lưu thất bại!", false);
        else say(rateMsg, rs.every(function (r) { return r.reloaded; }) ? "Đã lưu và áp dụng cho máy chủ."
            : "Đã lưu. Không kết nối được máy chủ trung tâm: áp dụng khi khởi động lại máy chủ game.", true);
    });
};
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
        <tbody id="mItems"></tbody>
    </table>
    <button type="button" id="mSend">Gửi thư</button>
    <p class="msg" id="mMsg" hidden></p>
</div>
<div class="box">
    <h2>Gửi Xu / Vàng / Lễ kim / Huân chương</h2>
    <div class="row">
        <label>Tài khoản / tên nhân vật <input id="gUser"></label>
        <label>Xu <input id="gMoney" type="number" min="0" value="0"></label>
        <label>Vàng <input id="gGold" type="number" min="0" value="0"></label>
        <label>Lễ kim <input id="gGift" type="number" min="0" value="0"></label>
        <label>Huân chương <input id="gMedal" type="number" min="0" max="49995" value="0"></label>
        <button type="button" id="gSend">Gửi</button>
    </div>
    <p class="msg" id="gMsg" hidden></p>
</div>
<div class="box"><h2>Chọn vật phẩm</h2><div id="picker"></div></div>
<?php page_foot('
var mMsg = document.getElementById("mMsg"), gMsg = document.getElementById("gMsg");
var mailItems = itemTable(document.getElementById("mItems"), mMsg, 5, "Chưa có vật phẩm: thư chỉ có chữ.");
document.getElementById("mCheck").onclick = function () {
    var out = document.getElementById("mPlayer");
    api("player", { user: document.getElementById("mUser").value }, true).then(function (r) {
        out.textContent = r.error ? r.error : "Nhân vật " + r.player.NickName + " (tài khoản " + r.player.UserName + ", ID " + r.player.UserID
            + ", cấp " + r.player.Grade + ") · " + r.player.Money + " Xu · " + r.player.Gold + " Vàng · " + r.player.GiftToken + " Lễ kim · " + r.player.Medal + " Huân chương";
    });
};
document.getElementById("mSend").onclick = function () {
    var btn = this, items = mailItems.read();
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
        gold: +document.getElementById("gGold").value, gift: +document.getElementById("gGift").value, medal: +document.getElementById("gMedal").value }, true).then(function (r) {
        btn.disabled = false;
        say(gMsg, r.ok || r.error, !!r.ok);
    });
};
itemBrowser(document.getElementById("picker"), { cats: ' . $catsJson . ', onPick: mailItems.add });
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

<?php if ($tab === 'drop'):
    $hards = [-1 => 'Mọi độ khó', 0 => 'Dễ', 1 => 'Thường', 2 => 'Khó', 3 => 'Anh hùng', 4 => 'Sử thi'];
    $pves = $drops = [];
    try {
        $pves = db()->query("SELECT ID, Name FROM Project_Game34.Pve_Info WHERE Name IS NOT NULL AND Name <> '' ORDER BY Ordering, ID")->fetchAll();
        $drops = db()->query("SELECT d.*, p.Name AS PveName, g.Name AS ItemName FROM Project_Player34.Webshop_Dungeon_Drop d
            LEFT JOIN Project_Game34.Pve_Info p ON p.ID = d.PveID LEFT JOIN Project_Game34.Shop_Goods g ON g.TemplateID = d.TemplateID
            ORDER BY p.Ordering, d.PveID, d.HardLevel, d.ID")->fetchAll();
    } catch (Throwable $e) {
        error_log('webshop admin: ' . $e);
        echo '<p class="msg err">Lỗi: ' . h($e->getMessage()) . '</p>';
    }
?>
<div class="box">
    <h2>Thay vật phẩm rớt ở phó bản</h2>
    <p class="hint">Khi lưu, danh sách đã chọn sẽ <b>thay thế</b> drop bài gốc của phó bản/độ khó đó; nếu chọn “Mọi độ khó” thì thay toàn bộ cấu hình cũ của phó bản.
        Các drop item gốc từ quái, hòm và lửa trong trận cũng bị tắt khi có cấu hình GM.         EXP và phần thưởng nhiệm vụ khi hoàn thành không đổi; item nhiệm vụ rớt từ quái cũng bị tắt theo cấu hình này.
        Mỗi lần lật bài, từng vật phẩm được thử theo tỉ lệ; nếu nhiều món trúng cùng lúc thì chọn một món trong số đó cho lá bài.
        Vật phẩm không khóa, vĩnh viễn, chưa cường hóa / hợp thành. Máy chủ áp dụng trong tối đa 1 phút; danh sách icon được làm mới sau khi lưu.</p>
    <div class="row">
        <label>Phó bản <span class="filterPick"><input id="dPveFilter" type="search" placeholder="Lọc theo tên hoặc ID..." autocomplete="off">
            <select id="dPve"><option value="0">– chọn –</option>
            <?php foreach ($pves as $p): ?><option value="<?= (int) $p['ID'] ?>"><?= h($p['Name']) ?> (#<?= (int) $p['ID'] ?>)</option><?php endforeach; ?>
        </select></span></label>
        <label>Độ khó <select id="dHard"><?php foreach ($hards as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?></select></label>
    </div>
    <table class="mailItems">
        <thead><tr><th></th><th>Vật phẩm</th><th>Số lượng</th><th>Tỉ lệ rớt (%)</th><th></th></tr></thead>
        <tbody id="dItems"></tbody>
    </table>
    <button type="button" id="dSave">Lưu thay thế</button>
    <p class="msg" id="dMsg" hidden></p>
</div>
<div class="box"><h2>Chọn vật phẩm</h2><div id="picker"></div></div>
<?php
    // phó bản -> độ khó -> các dòng, giữ thứ tự của truy vấn
    $groups = [];
    foreach ($drops as $d) {
        $groups[(int) $d['PveID']]['name'] = $d['PveName'] ?? ('#' . $d['PveID']);
        $groups[(int) $d['PveID']]['hards'][(int) $d['HardLevel']][] = $d;
    }
?>
<div class="box">
    <h2>Vật phẩm rớt đang cài</h2>
    <p><button type="button" id="dRebuild">Cập nhật lại toàn bộ item phó bản lên game</button>
        <span class="hint">Làm mới icon đồ rớt trong phòng phó bản; người chơi tải lại trang (F5) để thấy.</span></p>
    <p class="msg" id="dRebuildMsg" hidden></p>
    <?php if (!$groups): ?>
        <p class="hint">Chưa cài vật phẩm rớt nào.</p>
    <?php else: ?>
    <form method="post" action="?tab=drop" id="dropList">
        <?= csrf_field() ?><input type="hidden" name="action" value="drop_delete">
        <div class="row dropTools">
            <label><input type="checkbox" class="dPick" data-scope="all"> Chọn tất cả</label>
            <button type="button" class="link" id="dOpenAll">Mở hết</button>
            <button type="button" class="link" id="dCloseAll">Thu gọn</button>
            <button type="submit" id="dDelete" disabled>Xóa mục đã chọn</button>
        </div>
        <?php foreach ($groups as $pveId => $g):
            $total = array_sum(array_map('count', $g['hards'])); ?>
            <details class="dropPve">
                <summary><input type="checkbox" class="dPick" data-scope="pve">
                    <b><?= h($g['name']) ?></b> <span class="hint">(#<?= (int) $pveId ?> · <?= $total ?> vật phẩm)</span></summary>
                <?php foreach ($g['hards'] as $hard => $rows): ?>
                    <details class="dropHard">
                        <summary><input type="checkbox" class="dPick" data-scope="hard">
                            <?= h($hards[$hard] ?? (string) $hard) ?> <span class="hint">(<?= count($rows) ?>)</span></summary>
                        <table>
                            <tr><th></th><th>Vật phẩm</th><th>Số lượng</th><th>Tỉ lệ</th></tr>
                            <?php foreach ($rows as $d): ?>
                                <tr>
                                    <td class="check"><input type="checkbox" class="dPick" name="ids[]" value="<?= (int) $d['ID'] ?>"></td>
                                    <td><?= h(($d['ItemName'] ?? '#') . ' (ID ' . $d['TemplateID'] . ')') ?></td>
                                    <td><?= (int) $d['Count'] ?></td>
                                    <td><?= h(rtrim(rtrim((string) $d['Rate'], '0'), '.')) ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </form>
    <?php endif; ?>
</div>
<?php page_foot('
var dItems = document.getElementById("dItems"), dMsg = document.getElementById("dMsg");
function dEmpty() {
    if (!dItems.querySelector("tr.it")) dItems.innerHTML = "<tr class=\"empty\"><td colspan=\"5\" class=\"hint\">Chưa chọn vật phẩm: bấm vật phẩm ở danh sách bên dưới.</td></tr>";
}
dEmpty();
function addDrop(it) {
    var empty = dItems.querySelector(".empty"); if (empty) empty.remove();
    var count = el("input", { type: "number", value: 1, min: 1, max: it.max, class: "n" });
    var rate = el("input", { type: "number", value: 10, min: 0.001, max: 100, step: "any", class: "n" });
    var tr = el("tr", { class: "it" }, [
        el("td", {}, [icon(it, "small")]),
        el("td", {}, [el("b", { text: it.name }), el("div", { class: "tid", text: "ID " + it.id + " · tối đa " + it.max + "/xấp" })]),
        el("td", {}, [count]), el("td", {}, [rate]),
        el("td", {}, [el("button", { type: "button", class: "link", text: "Xóa", onclick: function () { tr.remove(); dEmpty(); } })])]);
    tr.read = function () { return { id: it.id, count: +count.value || 1, rate: +rate.value || 0 }; };
    dItems.appendChild(tr);
    say(dMsg, "Đã thêm " + it.name + ".", true);
}
document.getElementById("dSave").onclick = function () {
    var btn = this, items = Array.prototype.map.call(dItems.querySelectorAll("tr.it"), function (tr) { return tr.read(); });
    btn.disabled = true;
    api("drop_add", { pve: +document.getElementById("dPve").value, hard: +document.getElementById("dHard").value, items: items }, true).then(function (r) {
        btn.disabled = false;
        say(dMsg, [r.ok, r.warning].filter(Boolean).join(" ") || r.error, !!r.ok && !r.warning);
        if (r.ok && !r.warning) setTimeout(function () { location.href = "?tab=drop"; }, 800);
    });
};
document.getElementById("dRebuild").onclick = function () {
    var btn = this, m = document.getElementById("dRebuildMsg");
    btn.disabled = true; say(m, "Đang cập nhật...", true);
    api("resource_rebuild", { name: "LoadPVEItems" }, true).then(function (r) {
        btn.disabled = false;
        say(m, r.ok ? "Đã cập nhật toàn bộ item phó bản." : (r.error || "Lỗi"), !!r.ok);
    });
};
itemBrowser(document.getElementById("picker"), { cats: ' . $catsJson . ', onPick: addDrop });
filterSelect(document.getElementById("dPveFilter"), document.getElementById("dPve"));
var dropList = document.getElementById("dropList");
if (dropList) {
    var dDelete = document.getElementById("dDelete");
    var rowsIn = function (scope) { return Array.prototype.slice.call(scope.querySelectorAll("input.dPick[name]")); };
    var mark = function (box, rows) {
        var on = rows.filter(function (r) { return r.checked; }).length;
        box.checked = rows.length > 0 && on === rows.length;
        box.indeterminate = on > 0 && on < rows.length;
    };
    var refresh = function () {
        dropList.querySelectorAll("details").forEach(function (d) { mark(d.querySelector("summary input.dPick"), rowsIn(d)); });
        mark(dropList.querySelector("input[data-scope=all]"), rowsIn(dropList));
        var n = rowsIn(dropList).filter(function (r) { return r.checked; }).length;
        dDelete.disabled = n === 0;
        dDelete.textContent = n ? "Xóa " + n + " mục đã chọn" : "Xóa mục đã chọn";
    };
    dropList.addEventListener("change", function (e) {
        var box = e.target, scope = box.dataset.scope;
        if (scope) {
            var area = scope === "all" ? dropList : box.closest("details");
            rowsIn(area).forEach(function (r) { r.checked = box.checked; });
        }
        refresh();
    });
    dropList.addEventListener("submit", function (e) {
        var n = rowsIn(dropList).filter(function (r) { return r.checked; }).length;
        if (!n || !confirm("Xóa " + n + " vật phẩm rớt đã chọn?")) e.preventDefault();
    });
    var openAll = function (open) { dropList.querySelectorAll("details").forEach(function (d) { d.open = open; }); };
    document.getElementById("dOpenAll").onclick = function () { openAll(true); };
    document.getElementById("dCloseAll").onclick = function () { openAll(false); };
}
'); exit; endif; ?>


<div class="box">
    <h2>Chỉnh vật phẩm thưởng nhiệm vụ</h2>
    <p class="hint">Chọn nhiệm vụ rồi sửa toàn bộ danh sách vật phẩm nhận khi hoàn thành. Có thể lưu danh sách rỗng nếu muốn bỏ hết vật phẩm.
        Sau khi lưu, máy chủ sẽ nạp lại dữ liệu nhiệm vụ; thay đổi áp dụng cho nhiệm vụ được nhận sau đó.</p>
    <label>Nhiệm vụ hiện có
        <span class="filterPick"><input id="qExistingFilter" type="search" placeholder="Lọc theo tên hoặc ID..." autocomplete="off">
        <select id="qExisting"><option value="">Đang tải...</option></select></span>
    </label>
    <div id="qExistingInfo" class="hint"></div>
    <table class="mailItems">
        <thead><tr><th>Vật phẩm</th><th>SL</th><th>Hạn ngày</th><th>Cường hóa</th><th>Công</th><th>Thủ</th><th>Nhanh</th><th>May mắn</th><th>Chọn lựa</th><th>Tính SL</th><th>Khóa</th><th></th></tr></thead>
        <tbody id="qExistingItems"></tbody>
    </table>
    <button type="button" id="qSaveRewards">Lưu vật phẩm thưởng</button>
    <button type="button" class="link" id="qUseExisting">Chọn vật phẩm cho nhiệm vụ đang sửa</button>
    <p class="msg" id="qExistingMsg" hidden></p>
    <h3>Chép thưởng từ nhiệm vụ khác</h3>
    <p class="hint">Lấy toàn bộ vật phẩm thưởng của nhiệm vụ nguồn, thay vào bảng đã chọn. Chưa lưu gì cả: xem lại rồi bấm "Lưu vật phẩm thưởng" (hoặc "Tạo nhiệm vụ").</p>
    <label>Nhiệm vụ nguồn
        <span class="filterPick"><input id="qCopyFilter" type="search" placeholder="Lọc theo tên hoặc ID..." autocomplete="off">
        <select id="qCopyFrom"><option value="">Đang tải...</option></select></span>
    </label>
    <button type="button" id="qCopyToExisting">Chép vào nhiệm vụ đang sửa</button>
    <button type="button" class="link" id="qCopyToNew">Chép vào nhiệm vụ mới (bên dưới)</button>
</div>

<div class="box">
    <h2>Tạo nhiệm vụ mới từ mẫu</h2>
    <p class="hint">Nhiệm vụ mới sao chép điều kiện hoàn thành từ mẫu được chọn (tối đa 4 điều kiện), không nối vào chuỗi nhiệm vụ cũ.
        Anh có thể đổi tên, mô tả, cấp độ, thiết lập lặp và vật phẩm thưởng. Điều kiện mẫu được giữ nguyên để tránh cấu hình loại điều kiện không được game hỗ trợ.</p>
    <label>Mẫu điều kiện
        <span class="filterPick"><input id="qTemplateFilter" type="search" placeholder="Lọc theo tên hoặc ID..." autocomplete="off">
        <select id="qTemplate"><option value="">Đang tải...</option></select></span>
    </label>
    <div id="qTemplateInfo" class="hint"></div>
    <label>Tên nhiệm vụ <input id="qTitle" class="wide" maxlength="250"></label>
    <label>Mô tả <textarea id="qDetail" rows="3" maxlength="1500"></textarea></label>
    <label>Mục tiêu hiển thị (tùy chọn, tối đa 50 ký tự) <input id="qObjective" maxlength="50"></label>
    <div class="row">
        <label>Cấp tối thiểu <input id="qMinLevel" type="number" min="1" max="200" value="1"></label>
        <label>Cấp tối đa <input id="qMaxLevel" type="number" min="1" max="200" value="60"></label>
        <label><input id="qCanRepeat" type="checkbox"> Cho phép lặp</label>
        <label>Chu kỳ (ngày) <input id="qRepeatInterval" type="number" min="1" max="3650" value="1"></label>
        <label>Số lần tối đa <input id="qRepeatMax" type="number" min="1" max="9999" value="1"></label>
    </div>
    <h3>Vật phẩm thưởng (tối đa 20)</h3>
    <table class="mailItems">
        <thead><tr><th>Vật phẩm</th><th>SL</th><th>Hạn ngày</th><th>Cường hóa</th><th>Công</th><th>Thủ</th><th>Nhanh</th><th>May mắn</th><th>Chọn lựa</th><th>Tính SL</th><th>Khóa</th><th></th></tr></thead>
        <tbody id="qNewItems"></tbody>
    </table>
    <button type="button" id="qCreate">Tạo nhiệm vụ</button>
    <button type="button" class="link" id="qUseNew">Chọn vật phẩm cho nhiệm vụ mới</button>
    <p class="msg" id="qNewMsg" hidden></p>
</div>
<div class="box"><h2>Chọn vật phẩm</h2><p class="hint" id="qPickerHint">Chọn khu vực nhận vật phẩm ở phía trên rồi bấm vào vật phẩm.</p><div id="picker"></div></div>
<?php page_foot('
var qExisting = document.getElementById("qExisting"), qTemplate = document.getElementById("qTemplate");
var qExistingItems = document.getElementById("qExistingItems"), qNewItems = document.getElementById("qNewItems");
var qExistingInfo = document.getElementById("qExistingInfo"), qTemplateInfo = document.getElementById("qTemplateInfo");
var qExistingMsg = document.getElementById("qExistingMsg"), qNewMsg = document.getElementById("qNewMsg");
var activeQuestTable = qExistingItems, selectedQuestId = 0, templateInfo = null;
function questNumber(value, min, max, step) {
    var input = document.createElement("input");
    input.type = "number"; input.value = value; input.min = min; input.max = max;
    if (step) input.step = step;
    input.className = "n";
    return input;
}
function questCheck(value) {
    var input = document.createElement("input");
    input.type = "checkbox"; input.checked = !!(+value);
    return input;
}
function questCell(row, child) {
    var cell = document.createElement("td");
    if (typeof child === "string") cell.textContent = child;
    else cell.appendChild(child);
    row.appendChild(cell);
}
function questAddItem(table, item) {
    if (table.querySelector("tr.empty")) table.innerHTML = "";
    var id = +(item.id || item.RewardItemID || 0);
    var name = item.name || item.itemName || ("Vật phẩm #" + id);
    var row = document.createElement("tr"); row.className = "it";
    var title = document.createElement("b"); title.textContent = name;
    var itemCell = document.createElement("td");
    itemCell.appendChild(title);
    var idText = document.createElement("div"); idText.className = "tid"; idText.textContent = "ID " + id;
    itemCell.appendChild(idText); row.appendChild(itemCell);
    var count = questNumber(item.count || item.itemCount || 1, 1, item.max || item.maxCount || 999999);
    var days = questNumber(item.days || 0, 0, 3650);
    var strength = questNumber(item.str || 0, 0, 15);
    var attack = questNumber(item.atk || 0, 0, 50);
    var defense = questNumber(item.def || 0, 0, 50);
    var agility = questNumber(item.agi || 0, 0, 50);
    var luck = questNumber(item.luck || 0, 0, 50);
    var isSelect = questCheck(item.isSelect || 0);
    var isCount = questCheck(item.isCount == null ? 1 : item.isCount);
    var isBind = questCheck(item.isBind == null ? 1 : item.isBind);
    [count, days, strength, attack, defense, agility, luck, isSelect, isCount, isBind].forEach(function (control) {
        questCell(row, control);
    });
    questCell(row, el("button", { type: "button", class: "link", text: "Xóa", onclick: function () {
        row.remove();
    }}));
    row.read = function () {
        return { id: id, count: +count.value, days: +days.value, str: +strength.value, atk: +attack.value,
            def: +defense.value, agi: +agility.value, luck: +luck.value, select: isSelect.checked,
            counted: isCount.checked, bind: isBind.checked };
    };
    table.appendChild(row);
}
function questReadItems(table) {
    return Array.prototype.map.call(table.querySelectorAll("tr.it"), function (row) { return row.read(); });
}
function questShowConditions(target, data) {
    target.innerHTML = "";
    var summary = "Nhiệm vụ #" + data.quest.ID + " · " + data.quest.Title + " · nhóm " + data.quest.CategoryID
        + " · cấp " + data.quest.NeedMinLevel + "–" + data.quest.NeedMaxLevel;
    target.appendChild(el("div", { class: "hint", text: summary }));
    data.conditions.forEach(function (condition) {
        target.appendChild(el("div", { class: "hint", text: "Điều kiện " + condition.CondictionID + " (loại "
            + condition.CondictionType + "): " + condition.CondictionTitle + " · tham số "
            + condition.Para1 + ", " + condition.Para2 + (condition.isOpitional ? " · tùy chọn" : "") }));
    });
}
function loadQuest(id) {
    selectedQuestId = +id || 0;
    qExistingInfo.textContent = "Đang tải nhiệm vụ...";
    qExistingItems.innerHTML = "";
    if (!selectedQuestId) return;
    api("quest_get", { id: selectedQuestId }, true).then(function (r) {
        if (r.error) { say(qExistingMsg, r.error, false); return; }
        questShowConditions(qExistingInfo, r);
        r.rewards.forEach(function (reward) { questAddItem(qExistingItems, reward); });
        if (!r.rewards.length) qExistingItems.innerHTML = "<tr class=\"empty\"><td colspan=\"12\" class=\"hint\">Nhiệm vụ hiện chưa có vật phẩm thưởng.</td></tr>";
    });
}
function loadTemplate(id) {
    var templateId = +id || 0;
    templateInfo = null;
    qTemplateInfo.textContent = "Đang tải điều kiện mẫu...";
    if (!templateId) return;
    api("quest_get", { id: templateId }, true).then(function (r) {
        if (r.error) { say(qNewMsg, r.error, false); return; }
        templateInfo = r;
        questShowConditions(qTemplateInfo, r);
        document.getElementById("qMinLevel").value = r.quest.NeedMinLevel;
        document.getElementById("qMaxLevel").value = r.quest.NeedMaxLevel;
    });
}
document.getElementById("qUseExisting").onclick = function () {
    activeQuestTable = qExistingItems;
    document.getElementById("qPickerHint").textContent = "Vật phẩm được thêm vào nhiệm vụ đang sửa.";
};
document.getElementById("qUseNew").onclick = function () {
    activeQuestTable = qNewItems;
    document.getElementById("qPickerHint").textContent = "Vật phẩm được thêm vào nhiệm vụ mới.";
};
qExisting.onchange = function () { loadQuest(this.value); };
qTemplate.onchange = function () { loadTemplate(this.value); };
filterSelect(document.getElementById("qExistingFilter"), qExisting);
filterSelect(document.getElementById("qTemplateFilter"), qTemplate);
var qCopyFrom = document.getElementById("qCopyFrom");
filterSelect(document.getElementById("qCopyFilter"), qCopyFrom);
function questCopyRewards(table, msg) {
    var sourceId = +qCopyFrom.value;
    if (!sourceId) { say(qExistingMsg, "Chọn nhiệm vụ nguồn.", false); return; }
    api("quest_get", { id: sourceId }, true).then(function (r) {
        if (r.error) { say(qExistingMsg, r.error, false); return; }
        if (!r.rewards.length) { say(qExistingMsg, "Nhiệm vụ #" + sourceId + " không có vật phẩm thưởng để chép.", false); return; }
        table.innerHTML = "";
        r.rewards.forEach(function (reward) { questAddItem(table, reward); });
        say(msg, "Đã chép " + r.rewards.length + " vật phẩm từ nhiệm vụ #" + sourceId + ". Kiểm tra rồi bấm lưu.", true);
    });
}
document.getElementById("qCopyToExisting").onclick = function () {
    if (!selectedQuestId) { say(qExistingMsg, "Chọn nhiệm vụ cần chỉnh sửa.", false); return; }
    if (+qCopyFrom.value === selectedQuestId) { say(qExistingMsg, "Nhiệm vụ nguồn trùng với nhiệm vụ đang sửa.", false); return; }
    questCopyRewards(qExistingItems, qExistingMsg);
};
document.getElementById("qCopyToNew").onclick = function () { questCopyRewards(qNewItems, qNewMsg); };
document.getElementById("qSaveRewards").onclick = function () {
    var button = this, items = questReadItems(qExistingItems);
    if (!selectedQuestId) { say(qExistingMsg, "Chọn nhiệm vụ cần chỉnh sửa.", false); return; }
    button.disabled = true;
    api("quest_save_rewards", { id: selectedQuestId, items: items }, true).then(function (r) {
        button.disabled = false;
        say(qExistingMsg, [r.ok, r.warning, r.error].filter(Boolean).join(" "), !!r.ok && !r.warning);
        if (r.ok) loadQuest(selectedQuestId);
    });
};
document.getElementById("qCreate").onclick = function () {
    var button = this, title = document.getElementById("qTitle").value.trim();
    var items = questReadItems(qNewItems);
    if (!templateInfo || !title || !items.length) {
        say(qNewMsg, "Chọn mẫu điều kiện, nhập tên và thêm ít nhất một vật phẩm thưởng.", false);
        return;
    }
    button.disabled = true;
    api("quest_create", {
        templateId: +qTemplate.value, title: title, detail: document.getElementById("qDetail").value,
        objective: document.getElementById("qObjective").value, minLevel: +document.getElementById("qMinLevel").value,
        maxLevel: +document.getElementById("qMaxLevel").value, canRepeat: document.getElementById("qCanRepeat").checked,
        repeatInterval: +document.getElementById("qRepeatInterval").value, repeatMax: +document.getElementById("qRepeatMax").value,
        items: items
    }, true).then(function (r) {
        button.disabled = false;
        say(qNewMsg, [r.ok, r.warning, r.error].filter(Boolean).join(" "), !!r.ok && !r.warning);
        if (r.ok) {
            qNewItems.innerHTML = "";
            document.getElementById("qTitle").value = "";
            document.getElementById("qDetail").value = "";
            document.getElementById("qObjective").value = "";
            loadQuestList(r.questId);
        }
    });
};
function loadQuestList(selectNewId) {
    var previousTemplateId = qTemplate.value;
    api("quest_list", {}, true).then(function (r) {
        if (r.error) { say(qExistingMsg, r.error, false); return; }
        var previousCopyId = qCopyFrom.value;
        qExisting.innerHTML = ""; qTemplate.innerHTML = ""; qCopyFrom.innerHTML = "";
        qExisting.all = qTemplate.all = qCopyFrom.all = null;  // new list: the filters start again from it
        document.getElementById("qExistingFilter").value = document.getElementById("qTemplateFilter").value = "";
        document.getElementById("qCopyFilter").value = "";
        r.quests.forEach(function (quest) {
            var option = document.createElement("option");
            option.value = quest.ID;
            option.textContent = "#" + quest.ID + " " + quest.Title + " (cấp " + quest.NeedMinLevel + "–" + quest.NeedMaxLevel + ")";
            qExisting.appendChild(option);
            qCopyFrom.appendChild(option.cloneNode(true));
        });
        if (previousCopyId) qCopyFrom.value = previousCopyId;
        r.templates.forEach(function (quest) {
            var option = document.createElement("option");
            option.value = quest.ID;
            option.textContent = "#" + quest.ID + " " + quest.Title + " (loại " + quest.CategoryID + ", " + quest.ConditionCount + " điều kiện)";
            qTemplate.appendChild(option);
        });
        if (!r.quests.length) qExistingInfo.textContent = "Chưa có nhiệm vụ.";
        else {
            qExisting.value = selectNewId || r.quests[0].ID;
            loadQuest(qExisting.value);
        }
        if (!r.templates.length) qTemplateInfo.textContent = "Không tìm thấy mẫu nhiệm vụ phù hợp.";
        else {
            if (previousTemplateId && r.templates.some(function (q) { return +q.ID === +previousTemplateId; })) qTemplate.value = previousTemplateId;
            loadTemplate(qTemplate.value);
        }
    });
}
itemBrowser(document.getElementById("picker"), { cats: ' . $catsJson . ', onPick: function (item) {
    if (activeQuestTable.querySelectorAll("tr.it").length >= 20) {
        say(activeQuestTable === qExistingItems ? qExistingMsg : qNewMsg, "Đã đạt giới hạn vật phẩm.", false);
        return;
    }
    questAddItem(activeQuestTable, item);
} });
loadQuestList();
');
