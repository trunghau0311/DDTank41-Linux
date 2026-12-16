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

/** Validates quest reward rows and returns the Quest_Goods column values. */
function quest_reward_rows(array $items): array
{
    if (count($items) > 20) {
        return ['Tối đa 20 vật phẩm thưởng cho mỗi nhiệm vụ.', []];
    }

    $rows = [];
    foreach ($items as $entry) {
        $entry = (array) $entry;
        $item = get_sendable_item((int) ($entry['id'] ?? 0));
        if ($item === null) {
            return ['Vật phẩm ID ' . (int) ($entry['id'] ?? 0) . ' không có trong game, không dùng được.', []];
        }
        $bounded = fn(string $key, int $max) => max(0, min($max, (int) ($entry[$key] ?? 0)));
        $rows[] = [
            (int) $item['TemplateID'],
            clamp_count($item, (int) ($entry['count'] ?? 1)),
            $bounded('days', 3650),
            $bounded('str', 15),
            $bounded('atk', 50),
            $bounded('def', 50),
            $bounded('agi', 50),
            $bounded('luck', 50),
            empty($entry['select']) ? 0 : 1,
            empty($entry['counted']) ? 0 : 1,
            empty($entry['bind']) ? 0 : 1,
        ];
    }
    return [null, $rows];
}

/** Rebuilds the webshop item list and reloads quest caches after a successful database change. */
function quest_change_result(string $message, int $questId): never
{
    $warnings = [];
    try {
        rebuild_obtainable();
    } catch (Throwable $e) {
        error_log('webshop quest item list: ' . $e);
        $warnings[] = 'Không cập nhật được danh sách vật phẩm webshop.';
    }
    [$resourceOk, $resourceWarning] = rebuild_request_resource('QuestList');
    if (!$resourceOk) {
        $warnings[] = $resourceWarning;
    }
    [$reloadOk, $reload] = admin_rpc('ReloadQuests');
    if (!$reloadOk || empty($reload['Reloaded'])) {
        $warnings[] = 'Đã lưu dữ liệu nhưng chưa nạp lại được nhiệm vụ trên máy chủ game; cần khởi động lại máy chủ.';
    }
    out([
        'ok' => $message,
        'questId' => $questId,
        'reloaded' => $reloadOk && !empty($reload['Reloaded']),
        'warning' => $warnings ? implode(' ', $warnings) : '',
    ]);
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

        case 'quest_list':
            $quests = db()->query("SELECT q.ID, q.QuestID AS CategoryID, COALESCE(q.Title, '') AS Title,
                    q.NeedMinLevel, q.NeedMaxLevel
                FROM Project_Game34.Quest q ORDER BY q.ID DESC")->fetchAll();
            $templates = db()->query("SELECT q.ID, q.QuestID AS CategoryID, COALESCE(q.Title, '') AS Title,
                    q.NeedMinLevel, q.NeedMaxLevel,
                    COUNT(c.QuestID) AS ConditionCount
                FROM Project_Game34.Quest q
                JOIN Project_Game34.Quest_Condiction c ON c.QuestID = q.ID
                WHERE q.IsOther = 0 AND q.TimeMode = 0 AND q.QuestID <> 10
                    AND q.PreQuestID IN ('0', '0,') AND q.NextQuestID IN ('0', '0,')
                GROUP BY q.ID, q.QuestID, q.Title, q.NeedMinLevel, q.NeedMaxLevel
                HAVING COUNT(c.QuestID) BETWEEN 1 AND 4
                ORDER BY q.ID DESC")->fetchAll();
            out(['quests' => $quests, 'templates' => $templates]);

        case 'quest_get':
            $questId = (int) ($in['id'] ?? 0);
            $st = db()->prepare("SELECT ID, QuestID AS CategoryID, COALESCE(Title, '') AS Title,
                    COALESCE(Detail, '') AS Detail, COALESCE(Objective, '') AS Objective, NeedMinLevel, NeedMaxLevel,
                    CanRepeat, RepeatInterval, RepeatMax
                FROM Project_Game34.Quest WHERE ID = ?");
            $st->execute([$questId]);
            $quest = $st->fetch();
            if (!$quest) {
                out(['error' => 'Không tìm thấy nhiệm vụ.']);
            }
            $st = db()->prepare("SELECT CondictionID, CondictionType, CondictionTitle, Para1, Para2, isOpitional
                FROM Project_Game34.Quest_Condiction WHERE QuestID = ? ORDER BY CondictionID");
            $st->execute([$questId]);
            $conditions = $st->fetchAll();
            $st = db()->prepare("SELECT r.RewardItemID AS id, r.RewardItemCount AS itemCount,
                    r.RewardItemValid AS days, r.StrengthenLevel AS str, r.AttackCompose AS atk,
                    r.DefendCompose AS def, r.AgilityCompose AS agi, r.LuckCompose AS luck,
                    r.IsSelect AS isSelect, r.IsCount AS isCount, r.IsBind AS isBind,
                    (SELECT g.Name FROM Project_Game34.Shop_Goods g WHERE g.TemplateID = r.RewardItemID LIMIT 1) AS itemName,
                    (SELECT g.MaxCount FROM Project_Game34.Shop_Goods g WHERE g.TemplateID = r.RewardItemID LIMIT 1) AS maxCount
                FROM Project_Game34.Quest_Goods r WHERE r.QuestID = ? ORDER BY r._row");
            $st->execute([$questId]);
            out(['quest' => $quest, 'conditions' => $conditions, 'rewards' => $st->fetchAll()]);

        case 'quest_save_rewards':
            $questId = (int) ($in['id'] ?? 0);
            [$error, $rows] = quest_reward_rows((array) ($in['items'] ?? []));
            if ($questId <= 0) {
                $error = $error ?? 'Nhiệm vụ không hợp lệ.';
            }
            if ($error !== null) {
                out(['error' => $error]);
            }
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("SELECT 1 FROM Project_Game34.Quest WHERE ID = ?");
                $st->execute([$questId]);
                if (!$st->fetchColumn()) {
                    $pdo->rollBack();
                    out(['error' => 'Không tìm thấy nhiệm vụ.']);
                }
                $pdo->prepare("DELETE FROM Project_Game34.Quest_Goods WHERE QuestID = ?")->execute([$questId]);
                $st = $pdo->prepare("INSERT INTO Project_Game34.Quest_Goods
                    (QuestID, RewardItemID, IsSelect, RewardItemValid, RewardItemCount, StrengthenLevel,
                     AttackCompose, DefendCompose, AgilityCompose, LuckCompose, IsCount, IsBind)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($rows as [$itemId, $count, $days, $str, $atk, $def, $agi, $luck, $isSelect, $isCount, $isBind]) {
                    $st->execute([$questId, $itemId, $isSelect, $days, $count, $str, $atk, $def, $agi, $luck, $isCount, $isBind]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            quest_change_result("Đã lưu vật phẩm thưởng cho nhiệm vụ #$questId.", $questId);

        case 'quest_create':
            $templateId = (int) ($in['templateId'] ?? 0);
            $title = trim((string) ($in['title'] ?? ''));
            $detail = trim((string) ($in['detail'] ?? ''));
            $objective = trim((string) ($in['objective'] ?? ''));
            $minLevel = (int) ($in['minLevel'] ?? 0);
            $maxLevel = (int) ($in['maxLevel'] ?? 0);
            $canRepeat = !empty($in['canRepeat']);
            $repeatInterval = $canRepeat ? (int) ($in['repeatInterval'] ?? 0) : 0;
            $repeatMax = $canRepeat ? (int) ($in['repeatMax'] ?? 0) : 0;
            [$error, $rows] = quest_reward_rows((array) ($in['items'] ?? []));
            if ($title === '' || mb_strlen($title) > 250 || mb_strlen($detail) > 1500
                || mb_strlen($objective) > 50 || $minLevel < 1 || $maxLevel < $minLevel || $maxLevel > 200) {
                $error = $error ?? 'Hãy nhập tiêu đề, mô tả hợp lệ và cấp độ từ 1 đến 200.';
            } elseif ($canRepeat && ($repeatInterval < 1 || $repeatInterval > 3650 || $repeatMax < 1 || $repeatMax > 9999)) {
                $error = $error ?? 'Nhiệm vụ lặp cần chu kỳ 1–3650 ngày và số lần tối đa 1–9999.';
            } elseif (!$rows) {
                $error = $error ?? 'Chọn ít nhất 1 vật phẩm thưởng.';
            }
            if ($error !== null) {
                out(['error' => $error]);
            }

            $pdo = db();
            $lockName = 'webshop_quest_id';
            $locked = (int) $pdo->query("SELECT GET_LOCK(" . $pdo->quote($lockName) . ", 10)")->fetchColumn() === 1;
            if (!$locked) {
                out(['error' => 'Không thể khóa bộ cấp ID nhiệm vụ; hãy thử lại.']);
            }
            $failure = null;
            $questId = 0;
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("SELECT * FROM Project_Game34.Quest
                    WHERE ID = ? AND IsOther = 0 AND TimeMode = 0 AND QuestID <> 10
                        AND PreQuestID IN ('0', '0,') AND NextQuestID IN ('0', '0,')");
                $st->execute([$templateId]);
                $template = $st->fetch();
                $st = $pdo->prepare("SELECT CondictionID, CondictionType, CondictionTitle, Para1, Para2, isOpitional
                    FROM Project_Game34.Quest_Condiction WHERE QuestID = ? ORDER BY CondictionID");
                $st->execute([$templateId]);
                $conditions = $st->fetchAll();
                if (!$template || count($conditions) < 1 || count($conditions) > 4) {
                    $failure = 'Mẫu không hợp lệ hoặc có số điều kiện ngoài phạm vi 1–4.';
                    $pdo->rollBack();
                } else {
                    // QuestSite is a 200-byte completion bitset, so new quest IDs must stay within 1–1600.
                    $usedIds = $pdo->query("SELECT ID FROM Project_Game34.Quest WHERE ID BETWEEN 1 AND 1600
                        UNION SELECT QuestID FROM Project_Player34.QuestData WHERE QuestID BETWEEN 1 AND 1600")
                        ->fetchAll(PDO::FETCH_COLUMN);
                    $usedIds = array_fill_keys(array_map('intval', $usedIds), true);
                    for ($candidate = 1600; $candidate >= 1; $candidate--) {
                        if (!isset($usedIds[$candidate])) {
                            $questId = $candidate;
                            break;
                        }
                    }
                    if ($questId === 0) {
                        $failure = 'Không còn ID nhiệm vụ trống trong giới hạn hoàn thành của game (1–1600).';
                        $pdo->rollBack();
                    } else {
                        $columns = [
                            'ID', 'QuestID', 'Title', 'Detail', 'Objective', 'NeedMinLevel', 'NeedMaxLevel',
                            'PreQuestID', 'NextQuestID', 'IsOther', 'CanRepeat', 'RepeatInterval', 'RepeatMax',
                            'RewardGP', 'RewardGold', 'RewardGiftToken', 'RewardOffer', 'RewardRiches', 'RewardBuffID',
                            'RewardBuffDate', 'RewardMoney', 'RewardMedal', 'Rands', 'StartDate', 'EndDate',
                            'RandDouble', 'TimeMode', 'MapID', 'AutoEquip', 'Rank', 'StarLev', 'NotMustCount',
                        ];
                        $values = [
                            $questId, (int) $template['QuestID'], $title, $detail, $objective, $minLevel, $maxLevel,
                            '0,', '0,', 0, $canRepeat ? 1 : 0, $repeatInterval, $repeatMax,
                            0, 0, 0, 0, 0, 0, 0, 0, 0, '0.00',
                            '2000-01-01 00:00:00.000', '2050-12-31 23:59:59.000', 1, 0, 0, 0, '', 0,
                            (int) $template['NotMustCount'],
                        ];
                        $quotedColumns = '`' . implode('`,`', $columns) . '`';
                        $placeholders = implode(',', array_fill(0, count($columns), '?'));
                        $st = $pdo->prepare("INSERT INTO Project_Game34.Quest ($quotedColumns) VALUES ($placeholders)");
                        $st->execute($values);

                        $st = $pdo->prepare("INSERT INTO Project_Game34.Quest_Condiction
                            (QuestID, CondictionID, CondictionType, CondictionTitle, Para1, Para2, isOpitional)
                            VALUES (?, ?, ?, ?, ?, ?, ?)");
                        foreach ($conditions as $condition) {
                            $st->execute([
                                $questId, (int) $condition['CondictionID'], (int) $condition['CondictionType'],
                                (string) $condition['CondictionTitle'], (int) $condition['Para1'],
                                (int) $condition['Para2'], (int) $condition['isOpitional'],
                            ]);
                        }
                        $st = $pdo->prepare("INSERT INTO Project_Game34.Quest_Goods
                            (QuestID, RewardItemID, IsSelect, RewardItemValid, RewardItemCount, StrengthenLevel,
                             AttackCompose, DefendCompose, AgilityCompose, LuckCompose, IsCount, IsBind)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        foreach ($rows as [$itemId, $count, $days, $str, $atk, $def, $agi, $luck, $isSelect, $isCount, $isBind]) {
                            $st->execute([$questId, $itemId, $isSelect, $days, $count, $str, $atk, $def, $agi, $luck, $isCount, $isBind]);
                        }
                        $pdo->commit();
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            } finally {
                $pdo->query("SELECT RELEASE_LOCK(" . $pdo->quote($lockName) . ")");
            }
            if ($failure !== null) {
                out(['error' => $failure]);
            }
            quest_change_result("Đã tạo nhiệm vụ #$questId.", $questId);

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
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($hard === -1) {
                    $st = $pdo->prepare("DELETE FROM Project_Player34.Webshop_Dungeon_Drop WHERE PveID = ?");
                    $st->execute([$pve]);
                } else {
                    $st = $pdo->prepare("DELETE FROM Project_Player34.Webshop_Dungeon_Drop WHERE PveID = ? AND HardLevel = ?");
                    $st->execute([$pve, $hard]);
                }
                $st = $pdo->prepare("INSERT INTO Project_Player34.Webshop_Dungeon_Drop (PveID, HardLevel, TemplateID, Count, Rate) VALUES (?, ?, ?, ?, ?)");
                foreach ($rows as $r) {
                    $st->execute($r);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            [$resourceOk, $resourceWarning] = rebuild_request_resource('LoadPVEItems');
            out([
                'ok' => 'Đã thay danh sách rớt bài cho phó bản/độ khó này bằng ' . count($rows) . ' vật phẩm đã chọn. Máy chủ nhận cấu hình trong tối đa 1 phút.',
                'warning' => $resourceOk ? '' : $resourceWarning,
            ]);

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
