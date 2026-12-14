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
            max(1, (int) ($_GET['page'] ?? 1)), (int) ($_GET['sex'] ?? -1),
            (string) ($_GET['sort'] ?? ''), (string) ($_GET['src'] ?? ''));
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
        // up to CART_MAX stacks [{id, count, str}] (or one item as {id, count, str}); the same item may come
        // several times. They go out MAIL_SLOTS to a mail.
        $wanted = isset($in['items']) ? array_slice((array) $in['items'], 0, CART_MAX) : [$in];
        $limit = cfg()['daily_limit'];
        if (find_character($user) === null) {
            out(['error' => 'Tài khoản chưa tạo nhân vật trong game.']);
        }
        if ($limit > 0 && sends_today($user) >= $limit) {
            out(['error' => "Hôm nay bạn đã nhận đủ $limit lần. Quay lại vào ngày mai."]);
        }
        $items = [];
        $names = [];  // of each stack
        $total = [];  // "name (+str)" => count, for the messages
        foreach ($wanted as $w) {
            $item = get_sendable_item((int) ($w['id'] ?? 0));
            if ($item === null) {
                out(['error' => 'Vật phẩm ID ' . (int) ($w['id'] ?? 0) . ' không có trong game, không gửi được.']);
            }
            $count = clamp_count($item, (int) ($w['count'] ?? 1));
            $str = in_array((int) $item['CategoryID'], EQUIP_CATS, true)
                ? max(0, min(cfg()['max_strengthen'], (int) ($w['str'] ?? 0))) : 0;
            $items[] = [(int) $item['TemplateID'], $count, $str];
            $names[] = $item['Name'] . ($str > 0 ? " (+$str)" : '');
            $total[end($names)] = ($total[end($names)] ?? 0) + $count;
        }
        if (!$items) {
            out(['error' => 'Chưa chọn vật phẩm nào.']);
        }
        $list = fn(array $t) => implode(', ', array_map(fn($k) => "$k x{$t[$k]}", array_keys($t)));
        $mails = array_chunk($items, MAIL_SLOTS, true);
        $sent = 0;
        foreach ($mails as $n => $chunk) {
            $part = [];
            foreach ($chunk as $i => [, $count]) {
                $part[$names[$i]] = ($part[$names[$i]] ?? 0) + $count;
            }
            $chunk = array_values($chunk);
            $title = count($mails) > 1 ? 'Quà từ Webshop (' . ($n + 1) . '/' . count($mails) . ')' : 'Quà từ Webshop';
            [$ok, $text] = send_items($user, $chunk, $title, 'Bạn nhận được: ' . $list($part) . '.');
            if (!$ok) {
                if ($sent > 0) {
                    log_send($user, 'shop', implode(';', array_map(fn($i) => implode(':', $i), array_slice($items, 0, $sent))) . ' (gửi dở)');
                    out(['error' => "Đã gửi $sent/" . count($items) . " xấp, phần còn lại thất bại: $text"]);
                }
                out(['error' => 'Gửi thất bại: ' . $text]);
            }
            $sent += count($chunk);
        }
        log_send($user, 'shop', implode(';', array_map(fn($i) => implode(':', $i), $items)) . ' ' . $list($total));
        out(['ok' => 'Đã gửi vào thư trong game' . (count($mails) > 1 ? ' (' . count($mails) . ' thư)' : '') . ': ' . $list($total) . '.']);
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

        case 'rebuild_items':
            out(['count' => rebuild_obtainable()]);

        case 'item_stats':
            obtainable_ready();
            out([
                'obtainable' => (int) db()->query("SELECT COUNT(*) FROM Project_Player34.Webshop_Obtainable WHERE TemplateID > 0")->fetchColumn(),
                'total' => (int) db()->query("SELECT COUNT(*) FROM Project_Game34.Shop_Goods")->fetchColumn(),
            ]);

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
            $st = db()->prepare("SELECT UserID, UserName, NickName, Grade, Money, Gold, GiftToken, Medal FROM Project_Player34.Sys_Users_Detail
                WHERE (UserName = ? OR NickName = ? OR UserID = ?) AND IsExist = 1 LIMIT 1");
            $st->execute([$name, $name, ctype_digit($name) ? (int) $name : -1]);
            $p = $st->fetch();
            out($p ? ['player' => $p] : ['error' => "Không tìm thấy nhân vật \"$name\"."]);

        case 'sendmail':
            $to = trim((string) ($in['user'] ?? ''));
            [$error, $param] = mail_items((array) ($in['items'] ?? []), 5);
            if ($error !== null) {
                out(['error' => $error]);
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

        case 'rates':
            out(['rates' => rpc('GetGameRates')]);

        case 'rate_set':
            $d = rpc('SetGameRate', ['Name' => (string) ($in['name'] ?? ''), 'Value' => (int) ($in['value'] ?? 1)]);
            out(['saved' => !empty($d['Saved']), 'reloaded' => !empty($d['Reloaded'])]);

        case 'event_create':
            $name = trim((string) ($in['name'] ?? ''));
            $start = strtotime((string) ($in['start'] ?? '')) ?: time();
            $end = trim((string) ($in['end'] ?? '')) !== '' ? strtotime((string) $in['end']) : null;
            if ($name === '' || mb_strlen($name) > 100) {
                out(['error' => 'Hãy nhập tên sự kiện (tối đa 100 ký tự).']);
            }
            if ($end === false || ($end !== null && $end <= $start)) {
                out(['error' => 'Thời gian kết thúc phải sau thời gian bắt đầu.']);
            }
            [$error, $param] = mail_items((array) ($in['items'] ?? []), 20);
            if ($error === null && !$param) {
                $error = 'Hãy chọn ít nhất 1 vật phẩm.';
            }
            if ($error !== null) {
                out(['error' => $error]);
            }
            db()->prepare("INSERT INTO Project_Player34.Webshop_Event (Name, Items, StartAt, EndAt) VALUES (?, ?, ?, ?)")
                ->execute([$name, implode('|', $param), date('Y-m-d H:i:s', $start), $end === null ? null : date('Y-m-d H:i:s', $end)]);
            out(['ok' => "Đã tạo sự kiện \"$name\": " . param_names(implode('|', $param))]);

        case 'drop_add':
            // [{id, count, rate}] for one dungeon and difficulty; items unbound, permanent, not strengthened
            $pve = (int) ($in['pve'] ?? 0);
            $hard = max(-1, min(4, (int) ($in['hard'] ?? -1)));
            $st = db()->prepare("SELECT 1 FROM Project_Game34.Pve_Info WHERE ID = ?");
            $st->execute([$pve]);
            if (!$st->fetchColumn()) {
                out(['error' => 'Hãy chọn phó bản.']);
            }
            $rows = [];
            foreach (array_slice((array) ($in['items'] ?? []), 0, 50) as $it) {
                $it = (array) $it;
                $item = get_sendable_item((int) ($it['id'] ?? 0));
                if ($item === null) {
                    out(['error' => 'Vật phẩm ID ' . (int) ($it['id'] ?? 0) . ' không có trong game.']);
                }
                $rate = round((float) ($it['rate'] ?? 0), 3);
                if ($rate <= 0 || $rate > 100) {
                    out(['error' => 'Tỉ lệ rớt của ' . $item['Name'] . ' phải từ 0,001 đến 100%.']);
                }
                $rows[] = [$pve, $hard, (int) $item['TemplateID'], clamp_count($item, (int) ($it['count'] ?? 1)), $rate];
            }
            if (!$rows) {
                out(['error' => 'Hãy chọn ít nhất 1 vật phẩm.']);
            }
            $st = db()->prepare("INSERT INTO Project_Player34.Webshop_Dungeon_Drop (PveID, HardLevel, TemplateID, Count, Rate) VALUES (?, ?, ?, ?, ?)");
            foreach ($rows as $r) {
                $st->execute($r);
            }
            out(['ok' => 'Đã thêm ' . count($rows) . ' vật phẩm rớt. Máy chủ game áp dụng trong vòng 1 phút.']);

        case 'sendmoney':
            $to = trim((string) ($in['user'] ?? ''));
            $gold = max(0, (int) ($in['gold'] ?? 0));
            $money = max(0, (int) ($in['money'] ?? 0));
            $gift = max(0, (int) ($in['gift'] ?? 0));
            // Huân chương is item 11408 in the prop bag (GamePlayer.AddMedal), not a mail field: sent as up to
            // 5 locked, permanent stacks of 9999 in a second mail
            $medal = max(0, min(5 * 9999, (int) ($in['medal'] ?? 0)));
            if ($to === '' || $gold + $money + $gift + $medal === 0) {
                out(['error' => 'Hãy nhập tài khoản và số Xu / Vàng / Lễ kim / Huân chương.']);
            }
            $done = [];
            if ($gold + $money + $gift > 0) {
                $text = trim(strip_tags(str_replace('<br />', "\n", (string) rpc('SendMoney',
                    ['UserName' => $to, 'Gold' => $gold, 'Money' => $money, 'GiftToken' => $gift]))));
                if (mb_stripos($text, 'thành công') === false) {
                    out(['error' => $text]);
                }
                log_send($to, 'gm', "money $money gold $gold gift $gift");
                $done[] = preg_replace('/\s*\n\s*/', ' ', $text);
            }
            if ($medal > 0) {
                $param = [];
                for ($left = $medal; $left > 0; $left -= 9999) {
                    $param[] = '11408,' . min(9999, $left) . ',0,0,0,0,0,0,true';
                }
                $text = trim(strip_tags(str_replace('<br />', "\n", (string) rpc('SendMailByAdmin', [
                    'title' => 'Huân chương',
                    'content' => "Bạn nhận được $medal Huân chương.",
                    'UserName' => $to,
                    'param' => implode('|', $param),
                ]))));
                if (mb_stripos($text, 'thành công') === false) {
                    out(['error' => ($done ? implode(' ', $done) . ' Nhưng gửi Huân chương thất bại: ' : '') . $text]);
                }
                log_send($to, 'gm', "medal $medal");
                $done[] = "Đã gửi $medal Huân chương.";
            }
            out(['ok' => implode(' ', $done)]);
    }
    out(['error' => 'Không có chức năng ' . $action . '.'], 404);
} catch (Throwable $e) {
    error_log('webshop api: ' . $e);
    out(['error' => 'Lỗi máy chủ: ' . $e->getMessage()], 500);
}
