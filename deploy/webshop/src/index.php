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
try {
    $char = find_character($user);
    $cats = categories();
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
    <p class="msg" id="shopMsg" hidden></p>
    <div id="shop"></div>
</div>
<?php
page_foot('
var shopMsg = document.getElementById("shopMsg");
itemBrowser(document.getElementById("shop"), {
    cats: ' . json_encode($cats, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',
    card: function (it) {
        var count = it.max > 1 ? el("input", { type: "number", value: 1, min: 1, max: it.max, title: "Số lượng (tối đa " + it.max + ")" }) : null;
        var str = it.equip && APP.maxStr > 0 ? el("input", { type: "number", value: 0, min: 0, max: APP.maxStr, title: "Cường hóa" }) : null;
        var btn = el("button", { type: "button", text: "Nhận" });
        btn.onclick = function () {
            btn.disabled = true;
            api("claim", { id: it.id, count: count ? +count.value : 1, str: str ? +str.value : 0 }, true).then(function (r) {
                btn.disabled = false;
                say(shopMsg, r.ok || r.error, !!r.ok);
                if (r.ok) { btn.textContent = "Đã nhận ✓"; setTimeout(function () { btn.textContent = "Nhận"; }, 2000); }
            });
        };
        return el("div", { class: "ctl" }, [
            count ? el("label", {}, ["SL ", count]) : null,
            str ? el("label", {}, ["+", str]) : null,
            btn]);
    }
});
');
