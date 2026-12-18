<?php
// Shared code of the webshop: settings, database, session, sending items through GameAdmin.Web.
declare(strict_types=1);

date_default_timezone_set(getenv('TZ') ?: 'Asia/Ho_Chi_Minh');

const APP_NAME = 'DanDanTang';           // Db_Membership application of the game accounts (Tank.Web SiteTitle)
const PER_PAGE = 30;
const MAIL_SLOTS = 5;                     // attachments of one in-game mail
const CART_MAX = 20;                      // stacks a player can claim at once (sent as several mails)
/** Item categories that can be strengthened (equipment, weapons, jewellery, wings, offhand). */
const EQUIP_CATS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 13, 14, 15, 17, 27, 31];

function env(string $key, string $default = ''): string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

function cfg(): array
{
    static $c = null;
    if ($c === null) {
        $public = rtrim(env('PUBLIC_URL', 'http://127.0.0.1:16200'), '/');
        $c = [
            'db_host' => env('DB_HOST', 'mariadb'),
            'db_port' => env('DB_PORT', '16207'),
            'db_user' => env('DB_USER', 'ddtank'),
            'db_pass' => env('DB_PASSWORD'),
            'admin_url' => rtrim(env('ADMIN_URL', 'http://game:16201'), '/'),
            'admin_pass' => env('ADMIN_PASSWORD'),
            'request_url' => rtrim(env('REQUEST_URL', 'http://game:16200/Request'), '/'),
            // Item icons: the game's own /resource/ (port 16200, already reachable by the players).
            'resource' => $public . '/resource/',
            'daily_limit' => max(0, (int) env('WEBSHOP_DAILY_LIMIT', '0')),
            'max_strengthen' => max(0, min(15, (int) env('WEBSHOP_MAX_STRENGTHEN', '12'))),
        ];
    }
    return $c;
}

/** Rebuilds one client data XML file through Tank.Request's restricted builder endpoint. */
/**
 * The client XML files the GM pages change (Tank.Request X.ashx writes X.xml from the database). The game container
 * is recreated on every build and deploy with its Tank.Request folder from the image, so they go back to the
 * repository's copies until rebuilt. Only these: a builder writes its file (and reports success) even when the
 * database read fails, so rebuilding the others (TemplateAllList...) could replace them with empty lists.
 */
const CLIENT_RESOURCES = ['LoadPVEItems' => 'Rớt đồ phó bản (icon trong phòng)', 'QuestList' => 'Danh sách nhiệm vụ'];

function rebuild_request_resource(string $resource): array
{
    if (!isset(CLIENT_RESOURCES[$resource])) {
        throw new InvalidArgumentException('Unsupported client resource.');
    }

    $url = cfg()['request_url'] . '/' . $resource . '.ashx';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    $marker = 'Build:' . $resource . '.xml,Success!';
    if ($body === false || $code !== 200 || !str_contains($body, $marker)) {
        error_log("webshop: rebuilding $resource failed (HTTP $code): " . ($error ?: substr((string) $body, 0, 300)));
        return [false, "Chưa làm mới được resource $resource.xml; hãy kiểm tra Tank.Request và quyền IP quản trị."];
    }

    return [true, ''];
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg();
        $pdo = new PDO(
            "mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4",
            $c['db_user'],
            $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        ensure_tables($pdo);
    }
    return $pdo;
}

/** Webshop tables, in Project_Player34 (the "ddtank" login can create tables there). */
function ensure_tables(PDO $pdo): void
{
    // GM events: every account may claim Items (SendMailByAdmin param) once between StartAt and EndAt.
    $pdo->exec("CREATE TABLE IF NOT EXISTS Project_Player34.Webshop_Event (
        ID INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        Name VARCHAR(100) NOT NULL,
        Items VARCHAR(4000) NOT NULL,
        StartAt DATETIME NOT NULL,
        EndAt DATETIME NULL,
        CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS Project_Player34.Webshop_Event_Claim (
        EventID INT NOT NULL,
        UserName VARCHAR(200) NOT NULL,
        ClaimedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (EventID, UserName)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // GM dungeon drop overrides, used by Game.Logic and the LoadPVEItems client resource builder.
    // HardLevel: 0 Dễ, 1 Thường, 2 Khó, 3 Anh hùng, 4 Sử thi, -1 every level. Rate: chance in percent.
    $pdo->exec("CREATE TABLE IF NOT EXISTS Project_Player34.Webshop_Dungeon_Drop (
        ID INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        PveID INT NOT NULL,
        HardLevel INT NOT NULL DEFAULT -1,
        TemplateID INT NOT NULL,
        Count INT NOT NULL DEFAULT 1,
        Rate DECIMAL(7,3) NOT NULL,
        CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (PveID)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Items that the game itself gives out (shops, drops, quests, boxes, events...): only these can be sent.
    $pdo->exec("CREATE TABLE IF NOT EXISTS Project_Player34.Webshop_Obtainable (
        TemplateID INT NOT NULL PRIMARY KEY,
        Sources VARCHAR(300) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS Project_Player34.Webshop_Log (
        ID INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        UserName VARCHAR(200) NOT NULL,
        Source VARCHAR(20) NOT NULL,
        Detail VARCHAR(2000) NOT NULL,
        CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (UserName, CreatedAt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function start_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
        session_name('webshop');
        session_start();
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function check_csrf(): bool
{
    return isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf']);
}

/** Game account login: Db_Membership keeps md5(password), as the login page of the game sends it. */
function check_game_login(string $user, string $pass): ?string
{
    $st = db()->prepare("SELECT u.UserName FROM Db_Membership.Mem_Users u
        JOIN Db_Membership.Mem_Application a ON a.ApplicationId = u.ApplicationId
        JOIN Db_Membership.Mem_UserInfo i ON i.ApplicationId = u.ApplicationId AND i.UserId = u.UserId
        WHERE a.ApplicationName = ? AND u.UserName = ? AND i.Password = ? LIMIT 1");
    $st->execute([APP_NAME, $user, md5($pass)]);
    $name = $st->fetchColumn();
    return $name === false ? null : (string) $name;
}

function find_character(string $user): ?array
{
    $st = db()->prepare("SELECT UserID, NickName, Grade, Sex, Money, Gold, State FROM Project_Player34.Sys_Users_Detail
        WHERE UserName = ? AND IsExist = 1 LIMIT 1");
    $st->execute([$user]);
    $row = $st->fetch();
    return $row ?: null;
}

/** Icon of an item template, same paths as GameAdmin.Web/ItemHtml.cs. */
function icon_url(array $item): string
{
    static $paths = [
        1 => 'image/equip/{s}/head/{p}/icon_1.png', 2 => 'image/equip/{s}/glass/{p}/icon_1.png',
        3 => 'image/equip/{s}/hair/{p}/icon_1.png', 4 => 'image/equip/{s}/eff/{p}/icon_1.png',
        5 => 'image/equip/{s}/cloth/{p}/icon_1.png', 6 => 'image/equip/{s}/face/{p}/icon_1.png',
        7 => 'image/arm/{p}/00.png', 27 => 'image/arm/{p}/00.png',
        8 => 'image/equip/armlet/{p}/icon.png', 9 => 'image/equip/ring/{p}/icon.png',
        11 => 'image/unfrightprop/{p}/icon.png', 30 => 'image/unfrightprop/{p}/icon.png',
        34 => 'image/unfrightprop/{p}/icon.png', 35 => 'image/unfrightprop/{p}/icon.png',
        36 => 'image/unfrightprop/{p}/icon.png', 40 => 'image/unfrightprop/{p}/icon.png',
        60 => 'image/unfrightprop/{p}/icon.png', 12 => 'image/task/{p}/icon.png',
        13 => 'image/equip/{s}/suits/{p}/icon_1.png', 14 => 'image/equip/necklace/{p}/icon.png',
        15 => 'image/equip/wing/{p}/icon.png', 16 => 'image/specialprop/chatBall/{p}/icon.png',
        17 => 'image/equip/offhand/{p}/icon.png', 31 => 'image/equip/offhand/{p}/icon.png',
        18 => 'image/cardbox/{p}/icon.png', 19 => 'image/prop/{p}/icon.png', 20 => 'image/prop/{p}/icon.png',
        23 => 'image/prop/{p}/icon.png', 28 => 'image/prop/{p}/icon.png', 29 => 'image/prop/{p}/icon.png',
        25 => 'image/gift/{p}/icon.png', 26 => 'image/card/{p}/icon.jpg',
        50 => 'image/petequip/arm/{p}/icon.png', 51 => 'image/petequip/hat/{p}/icon.png',
        52 => 'image/petequip/cloth/{p}/icon.png',
    ];
    $cat = (int) $item['CategoryID'];
    $pic = (string) $item['Pic'];
    if ($pic === '' || $pic === 'default' || !isset($paths[$cat])) {
        return '';
    }
    $sex = ((int) $item['NeedSex'] === 1) ? 'm' : 'f';
    return cfg()['resource'] . strtolower(str_replace(['{p}', '{s}'], [$pic, $sex], $paths[$cat]));
}

/**
 * Where the game gives out items: [label, SQL listing TemplateIDs]. An item no shop, drop, quest, box, event
 * or reward of the game refers to was never meant for players (unfinished or other versions' items, which
 * can break the client: worn, they left the lobby blank), so the webshop does not send it.
 */
const ITEM_SOURCES = [
    ['Shop', 'SELECT TemplateID FROM Project_Game34.Shop'],
    ['Rơi đồ', 'SELECT ItemId FROM Project_Game34.Drop_Item'],
    ['Nhiệm vụ', 'SELECT RewardItemID FROM Project_Game34.Quest_Goods'],
    ['Hộp quà', 'SELECT TemplateId FROM Project_Game34.Shop_Goods_Box'],
    ['Quà hằng ngày', 'SELECT TemplateID FROM Project_Game34.Daily_Award'],
    ['Quà đăng nhập', 'SELECT RewardItemID FROM Project_Game34.Login_Award_Item_Template'],
    ['Sự kiện', 'SELECT TemplateID FROM Project_Game34.Event_Award_Item'],
    ['Sự kiện', 'SELECT TemplateId FROM Project_Game34.Event_Reward_Goods'],
    ['Sự kiện', 'SELECT TemplateID FROM Project_Game34.Event_LiveGoods'],
    ['Hoạt động', 'SELECT ItemID FROM Project_Game34.Active_Award'],
    ['Hoạt động', 'SELECT TemplateID FROM Project_Game34.Active_Convert_Item'],
    ['Hoạt động', 'SELECT TemplateID FROM Project_Game34.Activity_System_Item'],
    ['Hoạt động', 'SELECT TemplateID FROM Project_Game34.Communal_Active_Award'],
    ['Guild', 'SELECT ItemID FROM Project_Game34.Consortia_TaskAward'],
    ['Liên đấu', 'SELECT TemplateID FROM Project_Game34.DailyLeagueAwardItems'],
    ['Sao may mắn', 'SELECT TemplateID FROM Project_Game34.LuckyStart_Topten_Award'],
    ['Hộp thời gian', 'SELECT TemplateID FROM Project_Game34.User_Box'],
    ['Hộp thời gian', 'SELECT TemplateID FROM Project_Game34.LoadUserBox'],
    // Item_Fusion.Reward is a FusionType: the game gives the item of that type at the level of the items put in (+0..2)
    ['Dung luyện', 'SELECT DISTINCT g.TemplateID FROM Project_Game34.Shop_Goods g
        JOIN Project_Game34.Item_Fusion f ON f.Reward = g.FusionType WHERE g.FusionType > 0'],
    // Gems Lv5 (attack 3115xx, defence 3125xx, attribute 3135xx, also the S ones): the next level of the Lv4 gems,
    // with pictures in the client, but this version's data has no drop or fusion for them; the webshop gives them.
    ['Châu báu Lv5', "SELECT TemplateID FROM Project_Game34.Shop_Goods
        WHERE CategoryID = 11 AND TemplateID BETWEEN 311500 AND 313599 AND Name LIKE '%Lv5%'"],
    // Badges (category 40): all 23 have pictures in the client, but only the recruit one drops; the webshop gives them all.
    ['Huy hiệu', 'SELECT TemplateID FROM Project_Game34.Shop_Goods WHERE CategoryID = 40'],
    // gems Lv4-5 and the S gems come only from upgrading a gem (each row: a gem and the one it upgrades to)
    ['Nâng cấp châu báu', 'SELECT TemplateID FROM Project_Game34.Rune_Template'],
    ['Nâng cấp châu báu', 'SELECT NextTemplateID FROM Project_Game34.Rune_Template'],
    ['Quà người chơi cũ', 'SELECT RewardItemID FROM Project_Game34.Old_Player_Award_Info'],
];

/** The source labels an item can have in Webshop_Obtainable.Sources (filter of the item browser). */
function source_labels(): array
{
    return array_values(array_unique(array_merge(array_column(ITEM_SOURCES, 0), ['Phó bản'])));
}

/** Fills Webshop_Obtainable from ITEM_SOURCES and the dungeon rewards (Pve_Info). Returns the number of items. */
function rebuild_obtainable(): int
{
    $pdo = db();
    $known = array_flip(array_map('intval', $pdo->query("SELECT TemplateID FROM Project_Game34.Shop_Goods")->fetchAll(PDO::FETCH_COLUMN)));
    $found = [];
    $add = function (int $id, string $label) use (&$found, $known): void {
        if ($id > 0 && isset($known[$id])) {
            $found[$id][$label] = true;
        }
    };
    foreach (ITEM_SOURCES as [$label, $sql]) {
        try {
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $add((int) $id, $label);
            }
        } catch (PDOException $e) {
            error_log("webshop: item source skipped ($sql): " . $e->getMessage());
        }
    }
    try {
        // dungeon rewards: lists of TemplateIDs per difficulty
        foreach ($pdo->query("SELECT SimpleTemplateIds, NormalTemplateIds, HardTemplateIds, TerrorTemplateIds
                FROM Project_Game34.Pve_Info")->fetchAll(PDO::FETCH_NUM) as $row) {
            foreach ($row as $list) {
                foreach (preg_split('/[^0-9]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY) as $id) {
                    $add((int) $id, 'Phó bản');
                }
            }
        }
    } catch (PDOException $e) {
        error_log('webshop: Pve_Info skipped: ' . $e->getMessage());
    }
    // Weapons: the strengthened copies of a weapon are other templates with the same name (mostly ID*10+1..4,
    // 7204 -> 72041..72044); keep only the base weapon, the lowest ID of each name.
    try {
        foreach ($pdo->query("SELECT g.TemplateID FROM Project_Game34.Shop_Goods g
                WHERE g.CategoryID IN (7, 27) AND EXISTS (SELECT 1 FROM Project_Game34.Shop_Goods b
                    WHERE b.CategoryID = g.CategoryID AND TRIM(b.Name) = TRIM(g.Name) AND b.TemplateID < g.TemplateID)")
                ->fetchAll(PDO::FETCH_COLUMN) as $id) {
            unset($found[(int) $id]);
        }
    } catch (PDOException $e) {
        error_log('webshop: weapon copies not filtered: ' . $e->getMessage());
    }
    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM Project_Player34.Webshop_Obtainable");
        $st = $pdo->prepare("INSERT INTO Project_Player34.Webshop_Obtainable (TemplateID, Sources) VALUES (?, ?)");
        foreach ($found as $id => $labels) {
            $st->execute([$id, mb_substr(implode(', ', array_keys($labels)), 0, 300)]);
        }
        $st->execute([0, obtainable_version()]);  // marker row: which source list built this
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return count($found);
}

/** Changes when ITEM_SOURCES or the rules of rebuild_obtainable() change (bump the number for a rule change). */
function obtainable_version(): string
{
    return 'v2:' . md5(json_encode(ITEM_SOURCES));
}

/** Builds the list of obtainable items the first time, and again after an update changed the sources
 *  (otherwise it stays until a GM rebuilds it, e.g. after adding items to a shop or a drop). */
function obtainable_ready(): void
{
    static $done = false;
    if (!$done) {
        $done = true;
        $st = db()->query("SELECT Sources FROM Project_Player34.Webshop_Obtainable WHERE TemplateID = 0");
        if ($st->fetchColumn() !== obtainable_version()) {
            rebuild_obtainable();
        }
    }
}

function is_obtainable(int $templateId): bool
{
    obtainable_ready();
    $st = db()->prepare("SELECT 1 FROM Project_Player34.Webshop_Obtainable WHERE TemplateID = ?");
    $st->execute([$templateId]);
    return (bool) $st->fetchColumn();
}

/** An item that may be sent: known and obtainable in the game, else null. */
function get_sendable_item(int $id): ?array
{
    $item = get_item($id);
    return $item !== null && is_obtainable($id) ? $item : null;
}

/** Item categories that have items, each with the icon of one of its items: [{id, name, icon}]. */
function categories(): array
{
    obtainable_ready();
    $rows = db()->query("SELECT c.ID, c.Name,
            (SELECT g.TemplateID FROM Project_Game34.Shop_Goods g
             WHERE g.CategoryID = c.ID AND g.Pic IS NOT NULL AND g.Pic NOT IN ('', 'default')
               AND g.TemplateID IN (SELECT TemplateID FROM Project_Player34.Webshop_Obtainable)
             ORDER BY g.TemplateID LIMIT 1) AS Sample
        FROM Project_Game34.Shop_Goods_Categorys c
        WHERE EXISTS (SELECT 1 FROM Project_Game34.Shop_Goods g WHERE g.CategoryID = c.ID
            AND g.TemplateID IN (SELECT TemplateID FROM Project_Player34.Webshop_Obtainable))
        ORDER BY c.ID")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $sample = $r['Sample'] !== null ? get_item((int) $r['Sample']) : null;
        $out[] = ['id' => (int) $r['ID'], 'name' => (string) $r['Name'], 'icon' => $sample ? icon_url($sample) : ''];
    }
    return $out;
}

/** ORDER BY of a search: the base stats (not armour or damage) from high to low, else by ID. */
function sort_sql(string $sort): string
{
    $by = [
        'sum' => '(Attack + Defence + Agility + Luck)',
        'atk' => 'Attack', 'def' => 'Defence', 'agi' => 'Agility', 'luck' => 'Luck',
    ];
    return isset($by[$sort]) ? $by[$sort] . ' DESC, TemplateID' : 'TemplateID';
}

/** Item search by name, category and sex (NeedSex: -1 all, 0 both, 1 male, 2 female), one page. Returns [rows, total]. */
function search_items(string $q, int $cat, int $page, int $sex = -1, string $sort = '', string $src = ''): array
{
    obtainable_ready();
    $where = ["Name IS NOT NULL", "Name <> ''"];
    $args = [];
    if (in_array($src, source_labels(), true)) {
        // Sources is "Shop, Rơi đồ, ..." (labels have no comma)
        $where[] = "TemplateID IN (SELECT TemplateID FROM Project_Player34.Webshop_Obtainable WHERE FIND_IN_SET(?, REPLACE(Sources, ', ', ',')))";
        $args[] = $src;
    } else {
        $where[] = "TemplateID IN (SELECT TemplateID FROM Project_Player34.Webshop_Obtainable)";
    }
    if ($q !== '') {
        if (ctype_digit($q)) {
            $where[] = "(Name LIKE ? OR TemplateID = ?)";
            $args[] = '%' . $q . '%';
            $args[] = (int) $q;
        } else {
            $where[] = "Name LIKE ?";
            $args[] = '%' . addcslashes($q, '%_\\') . '%';
        }
    }
    if ($cat > 0) {
        $where[] = "CategoryID = ?";
        $args[] = $cat;
    }
    if ($sex >= 0 && $sex <= 2) {
        $where[] = "NeedSex = ?";
        $args[] = $sex;
    }
    $w = implode(' AND ', $where);
    $st = db()->prepare("SELECT COUNT(*) FROM Project_Game34.Shop_Goods WHERE $w");
    $st->execute($args);
    $total = (int) $st->fetchColumn();
    $offset = max(0, ($page - 1) * PER_PAGE);
    $st = db()->prepare("SELECT TemplateID, Name, CategoryID, Pic, NeedSex, MaxCount, Description,
            Attack, Defence, Agility, Luck, NeedLevel, Property7,
            (SELECT o.Sources FROM Project_Player34.Webshop_Obtainable o WHERE o.TemplateID = Shop_Goods.TemplateID) AS Sources
        FROM Project_Game34.Shop_Goods WHERE $w ORDER BY " . sort_sql($sort) . " LIMIT " . PER_PAGE . " OFFSET $offset");
    $st->execute($args);
    return [$st->fetchAll(), $total];
}

function get_item(int $id): ?array
{
    $st = db()->prepare("SELECT TemplateID, Name, CategoryID, Pic, NeedSex, MaxCount FROM Project_Game34.Shop_Goods
        WHERE TemplateID = ? LIMIT 1");
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/** An item row as the search API sends it to the pages. */
function item_json(array $it): array
{
    return [
        'id' => (int) $it['TemplateID'],
        'name' => (string) $it['Name'],
        'cat' => (int) $it['CategoryID'],
        'max' => max(1, (int) $it['MaxCount']),
        'icon' => icon_url($it),
        'equip' => in_array((int) $it['CategoryID'], EQUIP_CATS, true),
        'desc' => trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '\\n'], "\n", (string) ($it['Description'] ?? '')))),
        // Property7 is the base damage of a weapon and the armour of a hat or cloth (GamePlayer.UpdateBaseAttack/Guard)
        'stats' => array_filter([
            'Công' => (int) ($it['Attack'] ?? 0), 'Thủ' => (int) ($it['Defence'] ?? 0),
            'Nhanh' => (int) ($it['Agility'] ?? 0), 'May mắn' => (int) ($it['Luck'] ?? 0),
            'Sát thương' => in_array((int) $it['CategoryID'], [7, 27], true) ? (int) ($it['Property7'] ?? 0) : 0,
            'Hộ giáp' => in_array((int) $it['CategoryID'], [1, 5], true) ? (int) ($it['Property7'] ?? 0) : 0,
        ]),
        'level' => (int) ($it['NeedLevel'] ?? 0),
        'sex' => (int) ($it['NeedSex'] ?? 0),
        'src' => (string) ($it['Sources'] ?? ''),
    ];
}

/** Count clamped to what one stack of the item can hold. */
function clamp_count(array $item, int $count): int
{
    $max = max(1, (int) $item['MaxCount']);
    return max(1, min($count, $max));
}

/**
 * Sends items by in-game mail, through GameAdmin.Web's page method SendMailByAdmin (the code the admin site uses).
 * $items: list of [TemplateID, Count, Strengthen]. Returns [ok, message].
 */
function send_items(string $userName, array $items, string $title, string $content): array
{
    $param = [];
    foreach ($items as [$tid, $count, $str]) {
        // TemplateID,Count,ValidDays(0 = permanent),Strengthen,Attack,Defend,Agility,Luck,IsBind
        $param[] = implode(',', [(int) $tid, (int) $count, 0, (int) $str, 0, 0, 0, 0, 'false']);
    }
    $res = admin_call('SendMailByAdmin', [
        'title' => $title,
        'content' => $content,
        'UserName' => $userName,
        'param' => implode('|', $param),
    ]);
    if ($res === null) {
        return [false, 'Không kết nối được máy chủ game. Thử lại sau.'];
    }
    $text = trim(strip_tags($res));
    return [mb_stripos($text, 'thành công') !== false, $text];
}

/** Calls a GameAdmin.Web page method; the answer's "d" as a string (null when the call failed). */
function admin_call(string $method, array $args): ?string
{
    [$ok, $d] = admin_rpc($method, $args);
    return $ok && !is_array($d) ? (string) $d : null;
}

/**
 * Calls a GameAdmin.Web page method (POST /Admin/mainRequest.ashx/{method}, JSON body, answer {"d": ...}),
 * logging in with the admin password (cookie kept in /tmp). Returns [ok, d].
 */
function admin_rpc(string $method, array $args = [], bool $retry = true): array
{
    $c = cfg();
    $jar = sys_get_temp_dir() . '/webshop-admin-cookie';
    if (!is_file($jar) && !admin_login($jar)) {
        return [false, null];
    }
    $ch = curl_init($c['admin_url'] . '/Admin/mainRequest.ashx/' . rawurlencode($method));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        // (object): an empty argument list must be {} (the server parses a JSON object), not []
        CURLOPT_POSTFIELDS => json_encode((object) $args, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (($code === 401 || $code === 302) && $retry) {
        @unlink($jar);
        return admin_rpc($method, $args, false);
    }
    if ($body === false || $code !== 200) {
        error_log("webshop: $method answered HTTP $code: " . substr((string) $body, 0, 300));
        return [false, null];
    }
    $json = json_decode($body, true);
    return is_array($json) && array_key_exists('d', $json) ? [true, $json['d']] : [false, null];
}

function admin_login(string $jar): bool
{
    $c = cfg();
    if ($c['admin_pass'] === '') {
        error_log('webshop: ADMIN_PASSWORD is not set');
        return false;
    }
    $ch = curl_init($c['admin_url'] . '/login');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['password' => $c['admin_pass'], 'ReturnUrl' => '/']),
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code !== 302) {
        error_log("webshop: admin login failed (HTTP $code)");
        @unlink($jar);
        return false;
    }
    return true;
}

function log_send(string $user, string $source, string $detail): void
{
    db()->prepare("INSERT INTO Project_Player34.Webshop_Log (UserName, Source, Detail, CreatedAt) VALUES (?, ?, ?, ?)")
        ->execute([$user, $source, mb_substr($detail, 0, 2000), date('Y-m-d H:i:s')]);
}

function sends_today(string $user): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM Project_Player34.Webshop_Log
        WHERE UserName = ? AND Source = 'shop' AND CreatedAt >= ?");
    $st->execute([$user, date('Y-m-d 00:00:00')]);
    return (int) $st->fetchColumn();
}

/**
 * GM items with their settings, [{id, count, days, str, atk, def, agi, luck, bind}], checked and clamped into
 * SendMailByAdmin's param entries "TemplateID,Count,ValidDays,Strengthen,Attack,Defend,Agility,Luck,IsBind".
 * Returns [error or null, entries]; at most $max items.
 */
function mail_items(array $items, int $max): array
{
    if (count($items) > $max) {
        return ["Tối đa $max vật phẩm.", []];
    }
    $param = [];
    foreach ($items as $it) {
        $it = (array) $it;
        $item = get_sendable_item((int) ($it['id'] ?? 0));
        if ($item === null) {
            return ['Vật phẩm ID ' . (int) ($it['id'] ?? 0) . ' không có trong game, không gửi được.', []];
        }
        $n = fn(string $k, int $top) => max(0, min($top, (int) ($it[$k] ?? 0)));
        $param[] = implode(',', [(int) $item['TemplateID'], clamp_count($item, (int) ($it['count'] ?? 1)),
            $n('days', 3650), $n('str', 15), $n('atk', 50), $n('def', 50), $n('agi', 50), $n('luck', 50),
            empty($it['bind']) ? 'false' : 'true']);
    }
    return [null, $param];
}

/** Names of the items of a SendMailByAdmin param ("TemplateID,Count,ValidDays,Strengthen,...|..."). */
function param_names(string $param): string
{
    $names = [];
    foreach (array_filter(explode('|', $param)) as $entry) {
        $f = explode(',', $entry);
        $it = get_item((int) $f[0]);
        $days = (int) ($f[2] ?? 0);
        $str = (int) ($f[3] ?? 0);
        $names[] = ($it ? $it['Name'] : '#' . (int) $f[0]) . ' x' . (int) ($f[1] ?? 1) . ($str > 0 ? " (+$str)" : '')
            . ($days > 0 ? " ($days ngày)" : '');
    }
    return implode(', ', $names);
}

/** $tab: "user" or "gm", the tab of the top bar shown as active. */
function page_head(string $title, string $tab = 'user'): void
{
    $a = fn(string $t): string => $t === $tab ? ' class="active"' : '';
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title><link rel="stylesheet" href="style.css?v=3"></head><body>'
        . '<nav class="tabs"><span class="brand">Gunny</span>'
        . '<a href="./"' . $a('user') . '>Người chơi</a><a href="admin.php"' . $a('gm') . '>GM</a></nav>'
        . '<div class="wrap">';
}

/** $js: extra script (with the CSRF token and the item categories in window.APP). */
function page_foot(string $js = ''): void
{
    if ($js !== '') {
        $app = ['csrf' => $_SESSION['csrf'] ?? '', 'equipCats' => EQUIP_CATS, 'maxStr' => cfg()['max_strengthen'],
            'sources' => source_labels()];
        echo '<script>window.APP=' . json_encode($app, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>'
            . '<script src="app.js?v=4"></script><script>' . $js . '</script>';
    }
    echo '</div></body></html>';
}

function pager(int $page, int $total, array $query): string
{
    $pages = (int) ceil($total / PER_PAGE);
    if ($pages <= 1) {
        return '';
    }
    $out = '<div class="pager">';
    $link = function (int $p, string $label) use ($query): string {
        return '<a href="?' . h(http_build_query($query + ['page' => $p])) . '">' . $label . '</a>';
    };
    if ($page > 1) {
        $out .= $link($page - 1, '&laquo; Trước');
    }
    $out .= ' Trang ' . $page . '/' . $pages . ' ';
    if ($page < $pages) {
        $out .= $link($page + 1, 'Sau &raquo;');
    }
    return $out . '</div>';
}
