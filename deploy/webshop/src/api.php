<?php
// JSON API of the webshop pages (fetch from app.js): item search, the player's own claims, and the GM tools,
// which call the same GameAdmin.Web page methods as the admin site on port 16201.
declare(strict_types=1);
require __DIR__ . '/lib.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** [ok, d] of admin_rpc, or a JSON error when the game server could not be reached. */
function rpc(string $method, array $args = []): mixed
{
    [$ok, $d] = admin_rpc($method, $args);
    if (!$ok) {
        out(['error' => 'Không kết nối được trang quản trị của máy chủ game (cổng 16201).'], 502);
    }
    return $d;
}

$action = (string) ($_GET['action'] ?? '');
$user = $_SESSION['user'] ?? null;
$isAdmin = !empty($_SESSION['admin']);
if ($user === null && !$isAdmin) {
    out(['error' => 'Hãy đăng nhập lại.'], 401);
}

try {
    if ($action === 'search') {
        [$rows, $total] = search_items(trim((string) ($_GET['q'] ?? '')), (int) ($_GET['cat'] ?? 0),
            max(1, (int) ($_GET['page'] ?? 1)));
        out(['items' => array_map('item_json', $rows), 'total' => $total, 'perPage' => PER_PAGE]);
    }

    // Everything else changes something: POST with the session's CSRF token in X-CSRF.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['csrf'] ?? '', (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        out(['error' => 'Phiên làm việc đã hết hạn, hãy tải lại trang.'], 403);
    }
    $in = json_decode((string) file_get_contents('php://input'), true);
    $in = is_array($in) ? $in : [];

    if ($action === 'claim') {
        if ($user === null) {
            out(['error' => 'Hãy đăng nhập tài khoản game.'], 401);
        }
        $item = get_item((int) ($in['id'] ?? 0));
        $limit = cfg()['daily_limit'];
        if ($item === null) {
            out(['error' => 'Không tìm thấy vật phẩm.']);
        }
        if (find_character($user) === null) {
            out(['error' => 'Tài khoản chưa tạo nhân vật trong game.']);
        }
        if ($limit > 0 && sends_today($user) >= $limit) {
            out(['error' => "Hôm nay bạn đã nhận đủ $limit lần. Quay lại vào ngày mai."]);
        }
        $count = clamp_count($item, (int) ($in['count'] ?? 1));
        $str = in_array((int) $item['CategoryID'], EQUIP_CATS, true)
            ? max(0, min(cfg()['max_strengthen'], (int) ($in['str'] ?? 0))) : 0;
        [$ok, $text] = send_items($user, [[(int) $item['TemplateID'], $count, $str]],
            'Quà từ Webshop', 'Bạn nhận được ' . $item['Name'] . ' từ Webshop.');
        if (!$ok) {
            out(['error' => 'Gửi thất bại: ' . $text]);
        }
        log_send($user, 'shop', $item['TemplateID'] . ':' . $count . ':' . $str . ' ' . $item['Name']);
        out(['ok' => 'Đã gửi ' . $item['Name'] . " x$count" . ($str > 0 ? " (+$str)" : '') . ' vào thư trong game.']);
    }

    if (!$isAdmin) {
        out(['error' => 'Cần đăng nhập GM.'], 403);
    }

    switch ($action) {
        case 'options':
            out(['options' => rpc('GetGameOptions')]);

        case 'option_set':
            $d = rpc('SetGameOption', ['Name' => (string) ($in['name'] ?? ''), 'Value' => !empty($in['value'])]);
            out(['saved' => !empty($d['Saved']), 'reloaded' => !empty($d['Reloaded'])]);

        case 'notices':
            out(['notices' => rpc('GetEdictums')]);

        case 'notice_save':
            $d = rpc('SaveEdictum', [
                'ID' => (int) ($in['ID'] ?? 0),
                'Title' => (string) ($in['Title'] ?? ''),
                'Text' => (string) ($in['Text'] ?? ''),
                'BeginDate' => (string) ($in['BeginDate'] ?? ''),
                'EndDate' => (string) ($in['EndDate'] ?? ''),
            ]);
            out(['saved' => !empty($d['Saved']), 'reloaded' => !empty($d['Reloaded'])]);

        case 'notice_delete':
            $d = rpc('DeleteEdictum', ['ID' => (int) ($in['ID'] ?? 0)]);
            out(['saved' => !empty($d['Saved']), 'reloaded' => !empty($d['Reloaded'])]);

        case 'player':
            $name = trim((string) ($in['user'] ?? ''));
            $st = db()->prepare("SELECT UserID, UserName, NickName, Grade, Money, Gold, GiftToken FROM Project_Player34.Sys_Users_Detail
                WHERE (UserName = ? OR NickName = ? OR UserID = ?) AND IsExist = 1 LIMIT 1");
            $st->execute([$name, $name, ctype_digit($name) ? (int) $name : -1]);
            $p = $st->fetch();
            out($p ? ['player' => $p] : ['error' => "Không tìm thấy nhân vật \"$name\"."]);

        case 'sendmail':
            $to = trim((string) ($in['user'] ?? ''));
            $param = [];
            foreach (array_slice((array) ($in['items'] ?? []), 0, 5) as $it) {
                $item = get_item((int) ($it['id'] ?? 0));
                if ($item === null) {
                    out(['error' => 'Không có vật phẩm ID ' . (int) ($it['id'] ?? 0) . '.']);
                }
                $n = fn(string $k, int $max) => max(0, min($max, (int) ($it[$k] ?? 0)));
                // TemplateID,Count,ValidDays,Strengthen,Attack,Defend,Agility,Luck,IsBind
                $param[] = implode(',', [(int) $item['TemplateID'], clamp_count($item, (int) ($it['count'] ?? 1)),
                    $n('days', 3650), $n('str', 15), $n('atk', 50), $n('def', 50), $n('agi', 50), $n('luck', 50),
                    empty($it['bind']) ? 'false' : 'true']);
            }
            if ($to === '') {
                out(['error' => 'Hãy nhập tài khoản hoặc tên nhân vật.']);
            }
            $text = trim(strip_tags(str_replace('<br />', "\n", (string) rpc('SendMailByAdmin', [
                'title' => (string) ($in['title'] ?? ''),
                'content' => (string) ($in['content'] ?? ''),
                'UserName' => $to,
                'param' => implode('|', $param),
            ]))));
            $ok = mb_stripos($text, 'thành công') !== false;
            if ($ok) {
                log_send($to, 'gm', implode('|', $param) . ' ' . (string) ($in['title'] ?? ''));
            }
            out($ok ? ['ok' => $text] : ['error' => $text]);

        case 'sendmoney':
            $to = trim((string) ($in['user'] ?? ''));
            $gold = max(0, (int) ($in['gold'] ?? 0));
            $money = max(0, (int) ($in['money'] ?? 0));
            $gift = max(0, (int) ($in['gift'] ?? 0));
            if ($to === '' || $gold + $money + $gift === 0) {
                out(['error' => 'Hãy nhập tài khoản và số Xu / Vàng / Lễ kim.']);
            }
            $text = trim(strip_tags(str_replace('<br />', "\n", (string) rpc('SendMoney',
                ['UserName' => $to, 'Gold' => $gold, 'Money' => $money, 'GiftToken' => $gift]))));
            $ok = mb_stripos($text, 'thành công') !== false;
            if ($ok) {
                log_send($to, 'gm', "money $money gold $gold gift $gift");
            }
            out($ok ? ['ok' => preg_replace('/\s*\n\s*/', ' ', $text)] : ['error' => $text]);
    }
    out(['error' => 'Không có chức năng ' . $action . '.'], 404);
} catch (Throwable $e) {
    error_log('webshop api: ' . $e);
    out(['error' => 'Lỗi máy chủ: ' . $e->getMessage()], 500);
}
