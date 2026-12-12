<?php
// Webshop admin: giftcodes (create, list, delete). Login with the admin password (DDTANK_ADMIN_PASSWORD).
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
        } elseif ($isAdmin && $action === 'create') {
            [$ok, $msg] = create_giftcode();
        } elseif ($isAdmin && $action === 'delete') {
            $code = (string) ($_POST['code'] ?? '');
            db()->prepare("DELETE FROM Project_Player34.Webshop_Giftcode_Use WHERE Code = ?")->execute([$code]);
            db()->prepare("DELETE FROM Project_Player34.Webshop_Giftcode WHERE Code = ?")->execute([$code]);
            [$ok, $msg] = [true, "Đã xóa giftcode $code."];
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
        $item = get_item((int) $f[0]);
        if ($item === null) {
            return [false, 'Không có vật phẩm ID ' . (int) $f[0] . '.'];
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

page_head('Webshop - Quản lý giftcode');

if (!$isAdmin) {
    ?>
    <h1>Quản lý giftcode</h1>
    <div class="box login">
        <?php if ($msg) echo '<p class="msg err">' . h($msg) . '</p>'; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label>Mật khẩu admin <input name="password" type="password" required autofocus></label>
            <button>Đăng nhập</button>
        </form>
    </div>
    <?php
    page_foot();
    exit;
}

$codes = db()->query("SELECT * FROM Project_Player34.Webshop_Giftcode ORDER BY CreatedAt DESC")->fetchAll();
$q = trim((string) ($_GET['q'] ?? ''));
[$found] = $q !== '' ? search_items($q, 0, 1) : [[]];
?>
<div class="top">
    <h1>Quản lý giftcode</h1>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="link">Đăng xuất</button></form>
</div>
<?php if ($msg) echo '<p class="msg ' . ($ok ? 'ok' : 'err') . '">' . h($msg) . '</p>'; ?>

<div class="box">
    <h2>Tạo giftcode</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label>Mã (để trống = tạo ngẫu nhiên) <input name="code" maxlength="32"></label>
        <label>Vật phẩm, mỗi dòng: <code>ID SốLượng [CườngHóa]</code> (tối đa 5 dòng)
            <textarea name="items" rows="5" placeholder="11025 10&#10;7015 1 12"></textarea></label>
        <label>Số lượt dùng tối đa (0 = không giới hạn) <input type="number" name="maxuses" value="0" min="0"></label>
        <label>Hết hạn sau số ngày (0 = không hết hạn) <input type="number" name="days" value="0" min="0"></label>
        <button>Tạo</button>
    </form>
    <p class="hint">Mỗi tài khoản chỉ dùng 1 giftcode 1 lần.</p>
</div>

<div class="box">
    <h2>Tìm ID vật phẩm</h2>
    <form method="get" class="row"><label>Tên hoặc ID <input name="q" value="<?= h($q) ?>"></label><button>Tìm</button></form>
    <?php if ($found): ?>
        <table><tr><th>ID</th><th>Tên</th><th>Tối đa/xấp</th></tr>
        <?php foreach ($found as $it): ?>
            <tr><td><?= (int) $it['TemplateID'] ?></td><td><?= h($it['Name']) ?></td><td><?= (int) $it['MaxCount'] ?></td></tr>
        <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>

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
                <td><form method="post" onsubmit="return confirm('Xóa giftcode <?= h($gc['Code']) ?>?')"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="code" value="<?= h($gc['Code']) ?>">
                    <button class="link">Xóa</button></form></td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php
page_foot();
