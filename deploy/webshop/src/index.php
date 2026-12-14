<?php
// Player tab of the webshop: log in with the game account, browse items by category or name and get them
// free in the in-game mail (api.php?action=claim), redeem giftcodes.
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();

$msg = '';
$ok = false;
$user = $_SESSION['user'] ?? null;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if (!check_csrf()) {
            $msg = 'Phiên làm việc đã hết hạn, hãy thử lại.';
        } elseif ($action === 'login') {
            $name = trim((string) ($_POST['username'] ?? ''));
            $found = $name !== '' ? check_game_login($name, (string) ($_POST['password'] ?? '')) : null;
            if ($found === null) {
                sleep(1);
                $msg = 'Sai tài khoản hoặc mật khẩu.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = $user = $found;
                header('Location: ./');
                exit;
            }
        } elseif ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            header('Location: ./');
            exit;
        } elseif ($user !== null && $action === 'giftcode') {
            [$ok, $msg] = redeem_giftcode($user, strtoupper(trim((string) ($_POST['code'] ?? ''))));
        } elseif ($user !== null && $action === 'event') {
            [$ok, $msg] = claim_event($user, (int) ($_POST['id'] ?? 0));
        }
    }
} catch (Throwable $e) {
    error_log('webshop: ' . $e);
    $ok = false;
    $msg = 'Lỗi máy chủ, thử lại sau.';
}

function redeem_giftcode(string $user, string $code): array
{
    if ($code === '') {
        return [false, 'Hãy nhập giftcode.'];
    }
    if (find_character($user) === null) {
        return [false, 'Tài khoản chưa tạo nhân vật trong game.'];
    }
    $pdo = db();
    obtainable_ready();  // may build the item list: not inside the transaction below
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM Project_Player34.Webshop_Giftcode WHERE Code = ? FOR UPDATE");
        $st->execute([$code]);
        $gc = $st->fetch();
        $error = null;
        if (!$gc) {
            $error = 'Giftcode không tồn tại.';
        } elseif ($gc['ExpiresAt'] !== null && strtotime($gc['ExpiresAt']) < time()) {
            $error = 'Giftcode đã hết hạn.';
        } elseif ((int) $gc['MaxUses'] > 0 && (int) $gc['Used'] >= (int) $gc['MaxUses']) {
            $error = 'Giftcode đã hết lượt sử dụng.';
        } else {
            $st = $pdo->prepare("SELECT 1 FROM Project_Player34.Webshop_Giftcode_Use WHERE Code = ? AND UserName = ?");
            $st->execute([$code, $user]);
            if ($st->fetchColumn()) {
                $error = 'Bạn đã dùng giftcode này rồi.';
            }
        }
        if ($error !== null) {
            $pdo->rollBack();
            return [false, $error];
        }
        $pdo->prepare("INSERT INTO Project_Player34.Webshop_Giftcode_Use (Code, UserName) VALUES (?, ?)")->execute([$code, $user]);
        $pdo->prepare("UPDATE Project_Player34.Webshop_Giftcode SET Used = Used + 1 WHERE Code = ?")->execute([$code]);
        $items = parse_code_items($gc['Items']);
        foreach ($items as [$tid]) {
            if (!is_obtainable((int) $tid)) {
                $pdo->rollBack();
                return [false, 'Giftcode này có vật phẩm không còn được phép gửi (ID ' . (int) $tid . '). Báo GM tạo mã khác.'];
            }
        }
        [$sent, $text] = send_items($user, $items, 'Giftcode ' . $code, 'Quà từ giftcode ' . $code . '.');
        if (!$sent) {
            $pdo->rollBack();
            return [false, 'Gửi quà thất bại: ' . $text];
        }
        $pdo->commit();
        log_send($user, 'giftcode', $code . ' ' . $gc['Items']);
        return [true, 'Nhập giftcode thành công! Quà đã gửi vào thư trong game: ' . item_names($items)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** The events running now, each with Claimed = 1 when $user has taken its gift. */
function active_events(string $user): array
{
    $now = date('Y-m-d H:i:s');
    $st = db()->prepare("SELECT e.ID, e.Name, e.Items, e.EndAt,
            EXISTS (SELECT 1 FROM Project_Player34.Webshop_Event_Claim c WHERE c.EventID = e.ID AND c.UserName = ?) AS Claimed
        FROM Project_Player34.Webshop_Event e
        WHERE e.StartAt <= ? AND (e.EndAt IS NULL OR e.EndAt > ?) ORDER BY e.StartAt, e.ID");
    $st->execute([$user, $now, $now]);
    return $st->fetchAll();
}

/** Sends the gift of a running event once per account (same checks as a giftcode). */
function claim_event(string $user, int $id): array
{
    if (find_character($user) === null) {
        return [false, 'Tài khoản chưa tạo nhân vật trong game.'];
    }
    $pdo = db();
    obtainable_ready();  // may build the item list: not inside the transaction below
    $pdo->beginTransaction();
    try {
        $now = date('Y-m-d H:i:s');
        $st = $pdo->prepare("SELECT * FROM Project_Player34.Webshop_Event WHERE ID = ? AND StartAt <= ? AND (EndAt IS NULL OR EndAt > ?) FOR UPDATE");
        $st->execute([$id, $now, $now]);
        $ev = $st->fetch();
        $error = null;
        if (!$ev) {
            $error = 'Sự kiện không tồn tại hoặc đã kết thúc.';
        } else {
            $st = $pdo->prepare("SELECT 1 FROM Project_Player34.Webshop_Event_Claim WHERE EventID = ? AND UserName = ?");
            $st->execute([$id, $user]);
            if ($st->fetchColumn()) {
                $error = 'Bạn đã nhận quà sự kiện này rồi.';
            }
        }
        foreach ($ev ? array_filter(explode('|', $ev['Items'])) : [] as $entry) {
            if ($error === null && !is_obtainable((int) $entry)) {
                $error = 'Sự kiện có vật phẩm không còn được phép gửi (ID ' . (int) $entry . '). Báo GM sửa sự kiện.';
            }
        }
        if ($error !== null) {
            $pdo->rollBack();
            return [false, $error];
        }
        $pdo->prepare("INSERT INTO Project_Player34.Webshop_Event_Claim (EventID, UserName) VALUES (?, ?)")->execute([$id, $user]);
        $res = admin_call('SendMailByAdmin', [
            'title' => 'Sự kiện: ' . $ev['Name'],
            'content' => 'Quà sự kiện ' . $ev['Name'] . '.',
            'UserName' => $user,
            'param' => $ev['Items'],
        ]);
        $text = $res === null ? 'Không kết nối được máy chủ game. Thử lại sau.' : trim(strip_tags($res));
        if (mb_stripos($text, 'thành công') === false) {
            $pdo->rollBack();
            return [false, 'Gửi quà thất bại: ' . $text];
        }
        $pdo->commit();
        log_send($user, 'event', $id . ' ' . $ev['Items']);
        return [true, 'Đã nhận quà sự kiện "' . $ev['Name'] . '" vào thư trong game: ' . param_names($ev['Items'])];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

page_head('Webshop Gunny', 'user');

if ($user === null) {
    ?>
    <div class="box login">
        <h2>Đăng nhập bằng tài khoản game</h2>
        <?php if ($msg) echo '<p class="msg err">' . h($msg) . '</p>'; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>Tài khoản <input name="username" required autofocus autocomplete="username"></label>
            <label>Mật khẩu <input name="password" type="password" required autocomplete="current-password"></label>
            <button>Đăng nhập</button>
        </form>
        <p class="hint">GM đăng nhập ở tab <a href="admin.php">GM</a>.</p>
    </div>
    <?php
    page_foot();
    exit;
}

$char = null;
$cats = [];
$events = [];
try {
    $char = find_character($user);
    $cats = categories();
    $events = active_events($user);
} catch (Throwable $e) {
    error_log('webshop: ' . $e);
    $msg = 'Lỗi máy chủ, thử lại sau.';
}
$limit = cfg()['daily_limit'];
?>
<div class="top">
    <h1>Webshop</h1>
    <div>
        Tài khoản <b><?= h($user) ?></b>
        <?php if ($char): ?> · Nhân vật <b><?= h($char['NickName']) ?></b> (cấp <?= (int) $char['Grade'] ?>)
        <?php else: ?> · <span class="err">chưa tạo nhân vật</span><?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="link">Đăng xuất</button></form>
    </div>
</div>
<?php if ($msg) echo '<p class="msg ' . ($ok ? 'ok' : 'err') . '">' . h($msg) . '</p>'; ?>

<?php if ($events): ?>
<div class="box">
    <h2>Sự kiện</h2>
    <table>
        <?php foreach ($events as $ev): ?>
            <tr>
                <td><b><?= h($ev['Name']) ?></b><div class="hint"><?= $ev['EndAt'] ? 'Đến ' . h($ev['EndAt']) : 'Không giới hạn thời gian' ?></div></td>
                <td><?= h(param_names($ev['Items'])) ?></td>
                <td><?php if ($ev['Claimed']): ?><span class="hint">Đã nhận</span><?php else: ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="event">
                        <input type="hidden" name="id" value="<?= (int) $ev['ID'] ?>"><button>Nhận</button></form><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php endif; ?>

<div class="box">
    <form method="post" class="row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="giftcode">
        <label>Giftcode <input name="code" required maxlength="32" placeholder="Nhập giftcode"></label>
        <button>Nhận quà</button>
    </form>
</div>

<div class="box">
    <h2>Vật phẩm</h2>
    <p class="hint">Miễn phí, gửi vào <b>thư trong game</b> của nhân vật bạn (vĩnh viễn).
        <?= $limit > 0 ? "Mỗi ngày nhận tối đa $limit lần." : '' ?></p>
    <div class="cart" id="cartBox">
        <div class="cartHead"><b>Giỏ quà <span id="cartN">0</span>/<?= CART_MAX ?> xấp</b> <span class="hint">– bấm <b>Chọn</b> để thêm, một món chọn được nhiều lần; mỗi thư trong game chứa <?= MAIL_SLOTS ?> xấp</span></div>
        <div id="cartList" class="cartList"></div>
        <button type="button" id="cartSend" disabled>Nhận tất cả</button>
        <button type="button" class="link" id="cartClear">Xóa hết</button>
        <p class="msg" id="shopMsg" hidden></p>
    </div>
    <div id="shop"></div>
</div>
<?php
page_foot('
var CART_MAX = ' . CART_MAX . ', MAIL_SLOTS = ' . MAIL_SLOTS . ';
var shopMsg = document.getElementById("shopMsg"), cartList = document.getElementById("cartList");
var cartSend = document.getElementById("cartSend"), cart = [];  // [{it, count, str, times}]: times stacks of count
function cartStacks() { return cart.reduce(function (n, c) { return n + c.times; }, 0); }
function drawCart() {
    cartList.innerHTML = "";
    if (!cart.length) cartList.appendChild(el("span", { class: "hint", text: "Chưa chọn vật phẩm nào." }));
    cart.forEach(function (c, i) {
        cartList.appendChild(el("div", { class: "cartItem", title: c.it.name }, [
            icon(c.it, "small"),
            el("div", {}, [el("div", { class: "name", text: c.it.name }),
                el("div", { class: "tid", text: (c.times > 1 ? c.times + " xấp × " : "") + "x" + c.count + (c.str > 0 ? " · +" + c.str : "") })]),
            el("button", { type: "button", class: "link", text: "✕", title: c.times > 1 ? "Bớt 1 xấp" : "Bỏ ra",
                onclick: function () { if (--c.times < 1) cart.splice(i, 1); drawCart(); } })]));
    });
    var n = cartStacks(), mails = Math.ceil(n / MAIL_SLOTS);
    document.getElementById("cartN").textContent = n;
    cartSend.disabled = !n;
    cartSend.textContent = "Nhận tất cả (" + n + " xấp" + (mails > 1 ? ", " + mails + " thư" : "") + ")";
}
cartSend.onclick = function () {
    var items = [];
    cart.forEach(function (c) { for (var k = 0; k < c.times; k++) items.push({ id: c.it.id, count: c.count, str: c.str }); });
    cartSend.disabled = true;
    api("claim", { items: items }, true).then(function (r) {
        say(shopMsg, r.ok || r.error, !!r.ok);
        if (r.ok) cart = [];
        drawCart();
    });
};
/** Adds times stacks of count; the same item with the same count and level only raises times. False when full. */
function cartAdd(it, count, str, times) {
    times = Math.min(times, CART_MAX - cartStacks());
    if (times < 1) return false;
    var same = cart.find(function (x) { return x.it.id === it.id && x.count === count && x.str === str; });
    if (same) same.times += times;
    else cart.push({ it: it, count: count, str: str, times: times });
    return true;
}
document.getElementById("cartClear").onclick = function () { cart = []; drawCart(); say(shopMsg, "", true); };
drawCart();
itemBrowser(document.getElementById("shop"), {
    cats: ' . json_encode($cats, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',
    card: function (it) {
        // more than one stack (it.max) is split into several stacks
        var count = el("input", { type: "number", value: 1, min: 1, max: it.max * CART_MAX,
            title: "Số lượng" + (it.max > 1 ? " (1 xấp tối đa " + it.max + ")" : " (mỗi cái 1 xấp)") });
        var str = it.equip && APP.maxStr > 0 ? el("input", { type: "number", value: 0, min: 0, max: APP.maxStr, title: "Cường hóa (tối đa " + APP.maxStr + ")" }) : null;
        var btn = el("button", { type: "button", text: "Chọn" });
        btn.onclick = function () {
            var want = Math.max(1, Math.floor(+count.value || 1)), lv = str ? Math.max(0, Math.min(APP.maxStr, +str.value || 0)) : 0;
            var full = Math.floor(want / it.max), rest = want % it.max, before = cartStacks();
            if (full > 0) cartAdd(it, it.max, lv, full);
            if (rest > 0) cartAdd(it, rest, lv, 1);
            var added = cartStacks() - before;
            if (!added) { say(shopMsg, "Giỏ đã đủ " + CART_MAX + " xấp: nhận trước hoặc bỏ bớt.", false); return; }
            say(shopMsg, added < full + (rest > 0 ? 1 : 0)
                ? "Giỏ chỉ còn chỗ cho " + added + " xấp " + it.name + "." : "Đã thêm " + it.name + " x" + want + ".", added >= full + (rest > 0 ? 1 : 0));
            drawCart();
        };
        return el("div", { class: "ctl" }, [
            el("label", {}, ["SL ", count]),
            str ? el("label", {}, ["+", str]) : null,
            btn]);
    }
});
');
