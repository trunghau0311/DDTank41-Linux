<?php
// Webshop for players: log in with the game account, search items by name, get them free by mail, giftcodes.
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
        } elseif ($user !== null && $action === 'send') {
            $item = get_item((int) ($_POST['tid'] ?? 0));
            $limit = cfg()['daily_limit'];
            if ($item === null) {
                $msg = 'Không tìm thấy vật phẩm.';
            } elseif (find_character($user) === null) {
                $msg = 'Tài khoản chưa tạo nhân vật trong game.';
            } elseif ($limit > 0 && sends_today($user) >= $limit) {
                $msg = "Hôm nay bạn đã nhận đủ $limit lần. Quay lại vào ngày mai.";
            } else {
                $count = clamp_count($item, (int) ($_POST['count'] ?? 1));
                $str = max(0, min(cfg()['max_strengthen'], (int) ($_POST['str'] ?? 0)));
                [$ok, $text] = send_items($user, [[(int) $item['TemplateID'], $count, $str]],
                    'Quà từ Webshop', 'Bạn nhận được ' . $item['Name'] . ' từ Webshop.');
                if ($ok) {
                    log_send($user, 'shop', $item['TemplateID'] . ':' . $count . ':' . $str . ' ' . $item['Name']);
                    $msg = 'Đã gửi ' . $item['Name'] . " x$count" . ($str > 0 ? " (+$str)" : '') . ' vào thư trong game.';
                } else {
                    $msg = 'Gửi thất bại: ' . $text;
                }
            }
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

page_head('Webshop Gunny');

if ($user === null) {
    ?>
    <h1>Webshop Gunny</h1>
    <div class="box login">
        <h2>Đăng nhập bằng tài khoản game</h2>
        <?php if ($msg) echo '<p class="msg err">' . h($msg) . '</p>'; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>Tài khoản <input name="username" required autofocus></label>
            <label>Mật khẩu <input name="password" type="password" required></label>
            <button>Đăng nhập</button>
        </form>
    </div>
    <?php
    page_foot();
    exit;
}

$char = null;
$cats = [];
$rows = [];
$total = 0;
$q = trim((string) ($_GET['q'] ?? ''));
$cat = (int) ($_GET['cat'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
try {
    $char = find_character($user);
    $cats = categories();
    [$rows, $total] = search_items($q, $cat, $page);
} catch (Throwable $e) {
    error_log('webshop: ' . $e);
    $msg = 'Lỗi máy chủ, thử lại sau.';
}
$limit = cfg()['daily_limit'];
$maxStr = cfg()['max_strengthen'];
?>
<div class="top">
    <h1>Webshop Gunny</h1>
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
    <form method="get" class="row">
        <label>Tìm tên vật phẩm <input name="q" value="<?= h($q) ?>" placeholder="vd. Cánh, Đá cường hóa, 11025"></label>
        <label>Loại
            <select name="cat">
                <option value="0">Tất cả</option>
                <?php foreach ($cats as $c): ?>
                    <option value="<?= (int) $c['ID'] ?>"<?= $cat === (int) $c['ID'] ? ' selected' : '' ?>><?= h($c['Name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button>Tìm</button>
    </form>
    <p class="hint">Vật phẩm miễn phí, gửi vào <b>thư trong game</b> (vĩnh viễn).
        <?= $limit > 0 ? "Mỗi ngày nhận tối đa $limit lần." : '' ?> Tìm thấy <?= $total ?> vật phẩm.</p>
    <?= pager($page, $total, ['q' => $q, 'cat' => $cat]) ?>
    <div class="grid">
        <?php foreach ($rows as $it): $icon = icon_url($it); $max = max(1, (int) $it['MaxCount']); ?>
            <div class="item">
                <div class="icon"><?php if ($icon): ?><img src="<?= h($icon) ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?></div>
                <div class="name"><?= h($it['Name']) ?></div>
                <div class="tid">ID <?= (int) $it['TemplateID'] ?></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send">
                    <input type="hidden" name="tid" value="<?= (int) $it['TemplateID'] ?>">
                    <?php if ($max > 1): ?>
                        <label>SL <input type="number" name="count" value="1" min="1" max="<?= $max ?>"></label>
                    <?php endif; ?>
                    <?php if (in_array((int) $it['CategoryID'], [1, 2, 3, 4, 5, 6, 7, 8, 9, 13, 14, 15, 17, 27, 31], true) && $maxStr > 0): ?>
                        <label>+ <input type="number" name="str" value="0" min="0" max="<?= $maxStr ?>"></label>
                    <?php endif; ?>
                    <button>Nhận</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
    <?= pager($page, $total, ['q' => $q, 'cat' => $cat]) ?>
</div>
<?php
page_foot();
