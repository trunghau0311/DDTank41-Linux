<?php
// Creates test accounts with everything maxed (weapons +15 gold, cards, fight spirits, totem, pets, VIP...),
// built the way the game's own code builds these records (see the notes on each part).
// Run inside the webshop container, where lib.php gives the database:
//   docker exec -i ddtank-webshop-1 php -- preview              < deploy/tools/tao-acc-full.php
//   docker exec -i ddtank-webshop-1 php -- create 1 10 123      < deploy/tools/tao-acc-full.php   (acc1..acc10, password 123)
//   docker exec -i ddtank-webshop-1 php -- recreate 1 1 123     < deploy/tools/tao-acc-full.php   (xoa acc1 roi tao lai)
// "preview" only lists what would be given. "create" skips an existing account; "recreate" deletes it first.
// Every item goes straight into the bags (no mail attachments), with latent +80 where the game allows it.
// The accounts must be new (never logged in), so the game server holds nothing of them in memory.
declare(strict_types=1);
require '/var/www/html/lib.php';

const SEX = 1;                  // 1 = male (items for males or both)
const GRADE = 60;               // character level (pets level up to their own maximum, capped by this)
const STR_LEVEL = 15;           // +12 and "tang cap" 3
const COMPOSE = 50;             // hop thanh, the highest compose stone
const LATENT = 80;              // tiem nang, "Nguon suc manh" gives 80 to each stat
const YEARS = 10;               // VIP, gold plating and potential last this long
const CARD_LEVEL = 30;          // last level of CardUpdateInfo
const CARD_RESET = 39;          // CardResetHandler.MaxResetRoll
const SPIRIT_LEVEL = 5;         // Fight_Spirit_Templatelist levels 1..5
const HOLE_LEVEL = 5;           // HoleLevelUpExpList has 5 steps
const MOE_LEVEL = 50;           // Pet_Moe_Property levels 1..50
const PET_COUNT = 10;
const PROP_BAG = 120;           // all gems go into the prop bag; no mail (the UI shows the first 96)
const CULTIVATE_LEVEL = 70;     // Project_Game34.exerciseinfo has grades 1..70
const MONEY_MAX = 2147483647;   // Money (xu) and Gold (vang) are int(11)
// Hair, face, eyes, wings, necklace and badge keep latent +80; everything else loses it.
const LATENT_CATS = [2, 3, 4, 6, 13, 14, 15, 40];
// Sys_Users_Detail.Style slots: 1 hat, 2 eyes, 3 hair, 4 mask, 5 clothes, 6 face,
// 7 weapon, 8 suit, 9 wings, 10 bubble, 11 offhand, 12 ring.
const STYLE_SLOTS = [1 => 0, 2 => 1, 3 => 2, 5 => 4, 6 => 5, 7 => 6, 8 => 11, 9 => 13, 10 => 14, 11 => 15, 12 => 9];

$pdo = db();
$mode = $argv[1] ?? 'preview';
$G = 'Project_Game34';
$P = 'Project_Player34';

function q(string $sql, array $args = []): array
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}
function one(string $sql, array $args = []): mixed
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchColumn();
}
function obtainable_sql(string $col): string
{
    return "$col IN (SELECT TemplateID FROM Project_Player34.Webshop_Obtainable)";
}

// ---------------------------------------------------------------- what to give
obtainable_ready();
$sexOk = 'NeedSex IN (0, ' . SEX . ')';

// Weapons: the +15 template of a base weapon (Item_Strengthen_Goods chain) that can be gold plated
// (GoldEquipTemplateLoad row for that template); ranked by the gold version's stats. Base weapon must be in the game.
$weaponRows = q("SELECT s.OrginEquip base, s.GainEquip tid, g.Name, gl.NewTemplateId gold,
        gg.Attack a, gg.Defence d, gg.Agility ag, gg.Luck l, gg.Property7 dmg
    FROM $G.Item_Strengthen_Goods s
    JOIN $G.Shop_Goods g ON g.TemplateID = s.GainEquip AND g.CategoryID = 7 AND g.$sexOk
    JOIN $G.GoldEquipTemplateLoad gl ON gl.OldTemplateId = s.GainEquip
    JOIN $G.Shop_Goods gg ON gg.TemplateID = gl.NewTemplateId
    WHERE s.Level = " . STR_LEVEL . " AND s.CurrentEquip = s.OrginEquip AND " . obtainable_sql('s.OrginEquip') . "
    GROUP BY s.OrginEquip");
$weapons = [];
foreach (['dmg' => 'Sát thương', 'a' => 'Tấn công', 'd' => 'Phòng thủ', 'ag' => 'Nhanh nhẹn', 'l' => 'May mắn'] as $k => $label) {
    $best = null;
    foreach ($weaponRows as $w) {
        if (isset($weapons[$w['base']])) {
            continue;
        }
        $sum = $w['a'] + $w['d'] + $w['ag'] + $w['l'];
        if ($best === null || [$w[$k], $sum] > [$best[$k], $best['a'] + $best['d'] + $best['ag'] + $best['l']]) {
            $best = $w;
        }
    }
    if ($best) {
        $best['why'] = $label;
        $weapons[$best['base']] = $best;
    }
}
$weapons = array_values($weapons);

// Equipment with the biggest attack+defence+agility+luck, per slot (FindItemEpuipSlot), items that are in the game.
function best_items(int $cat, int $n, string $extra = ''): array
{
    global $G, $sexOk;
    return q("SELECT TemplateID tid, Name, Pic, Attack + Defence + Agility + Luck total FROM $G.Shop_Goods
        WHERE CategoryID = $cat AND $sexOk AND " . obtainable_sql('TemplateID') . " $extra
        ORDER BY total DESC, Quality DESC, TemplateID DESC LIMIT $n");
}
$equip = [];   // [tid, name, place]
foreach ([[1, 0, 'Nón'], [2, 1, 'Mắt/Kính'], [3, 2, 'Tóc'], [5, 4, 'Áo'], [6, 5, 'Mặt'],
         [13, 11, 'Set'], [14, 12, 'Dây chuyền'], [15, 13, 'Cánh'], [16, 14, 'Bong bóng'],
         [40, 17, 'Huy hiệu']] as [$cat, $place, $label]) {
    foreach (best_items($cat, 1) as $r) {
        $equip[] = [$r['tid'], $r['Name'], $place, $label];
    }
}
foreach (best_items(8, 2) as $i => $r) {
    $equip[] = [$r['tid'], $r['Name'], 7 + $i, 'Vòng tay'];
}
foreach (best_items(9, 2, 'AND TemplateID NOT IN (9022, 9122, 9222, 9322, 9422, 9522)') as $i => $r) {
    $equip[] = [$r['tid'], $r['Name'], 9 + $i, 'Nhẫn'];
}
$equip[] = [9522, 'Vật định tình+5', 16, 'Vật định tình'];   // ItemTemplateInfo.IsRing: the ring slot 16

// Keep the visual Style string in sync with the best equipped items ("TemplateID|Pic" per slot).
$styleById = [];
foreach ($equip as [$tid, , $place]) {
    $styleById[$place] = (int) $tid;
}
if ($weapons) {
    $styleById[6] = (int) $weapons[0]['tid'];
}
$styleParts = array_fill(0, 12, '');
foreach (STYLE_SLOTS as $slot => $place) {
    if (isset($styleById[$place])) {
        $pic = (string) one("SELECT Pic FROM $G.Shop_Goods WHERE TemplateID = ?", [$styleById[$place]]);
        $styleParts[$slot - 1] = $styleById[$place] . ($pic !== '' ? '|' . $pic : '');
    }
}
$styleString = implode(',', $styleParts) . ',,,,';


// Secondary weapons: the best of each kind (Property3: 31 shield = guard, 32 angel = heal, 132, 143).
$seconds = [];
foreach (q("SELECT DISTINCT Property3 FROM $G.Shop_Goods WHERE CategoryID = 17 AND CanStrengthen = 1") as $k) {
    $r = q("SELECT TemplateID tid, Name, Property7 FROM $G.Shop_Goods WHERE CategoryID = 17 AND CanStrengthen = 1
        AND Property3 = ? AND $sexOk AND " . obtainable_sql('TemplateID') . "
        ORDER BY Property7 DESC, Attack + Defence + Agility + Luck DESC, TemplateID DESC LIMIT 1", [$k['Property3']]);
    if ($r) {
        $seconds[] = $r[0];
    }
}
usort($seconds, fn($a, $b) => $b['Property7'] <=> $a['Property7']);

// Gems: attack S Lv5 x1 each, defence S Lv5 x2 each, attribute S Lv5 x15 each (Level 10 = the S Lv5 ones).
$gems = [];
foreach ([[311500, 311599, 1], [312500, 312599, 2], [313500, 313599, 15]] as [$from, $to, $n]) {
    foreach (q("SELECT TemplateID tid, Name FROM $G.Shop_Goods WHERE CategoryID = 11 AND Level = 10
            AND TemplateID BETWEEN $from AND $to ORDER BY TemplateID") as $r) {
        $gems[] = [$r['tid'], $r['Name'], $n];
    }
}

// Cards: every card with level data, base stats of its best card type (Card_Template_Info), reset rolls maxed.
$cards = q("SELECT g.TemplateID tid, g.Name, g.Attack + g.Defence + g.Agility + g.Luck
        + IFNULL((SELECT SUM(u.Attack + u.Defend + u.Agility + u.Lucky) FROM $G.CardUpdateInfo u WHERE u.Id = g.TemplateID), 0) score,
        IFNULL(t.AddAttack, 0) a, IFNULL(t.AddDefend, 0) d, IFNULL(t.AddAgility, 0) ag, IFNULL(t.AddLucky, 0) l
    FROM $G.Shop_Goods g
    LEFT JOIN $G.Card_Template_Info t ON t.CardID = g.TemplateID
        AND t.CardType = (SELECT MAX(CardType) FROM $G.Card_Template_Info x WHERE x.CardID = g.TemplateID)
    WHERE g.CategoryID = 26 AND g.TemplateID IN (SELECT Id FROM $G.CardUpdateInfo)
    ORDER BY score DESC, g.TemplateID");
$cardGP = (int) one("SELECT Exp FROM $G.CardUpdateCondition WHERE Level = ?", [CARD_LEVEL]);

// Pets: one per kind, 5 stars, evolved twice (template ID ending in 3), the 10 kinds with the best stats.
$petCfg = [];
foreach (q("SELECT Name, Value FROM $G.Pet_Config") as $r) {
    $petCfg[$r['Name']] = $r['Value'];
}
$petLevel = min((int) $petCfg['MaxLevel'], GRADE);   // PetInventory.MaxLevelByGrade
$pets = [];
foreach (q("SELECT * FROM $G.Pet_Template_Info WHERE StarLevel = 5 AND TemplateID % 10 = 1
        AND TemplateID + 2 IN (SELECT TemplateID FROM $G.Pet_Template_Info)") as $base) {
    $final = q("SELECT * FROM $G.Pet_Template_Info WHERE TemplateID = ?", [$base['TemplateID'] + 2])[0];
    $pet = make_pet($base, $final, $petLevel);
    $pet['score'] = $pet['Attack'] + $pet['Defence'] + $pet['Agility'] + $pet['Luck'] + intdiv($pet['Blood'], 10);
    if (!isset($pets[$base['KindID']]) || $pet['score'] > $pets[$base['KindID']]['score']) {
        $pets[$base['KindID']] = $pet;
    }
}
usort($pets, fn($a, $b) => $b['score'] <=> $a['score']);
$pets = array_slice($pets, 0, PET_COUNT);
// pet equipment (eqType: category 50 = 0 weapon, 51 = 1 hat, 52 = 2 clothes), the best of each
$petEquips = [];
foreach ([50 => 0, 51 => 1, 52 => 2] as $cat => $type) {
    $r = q("SELECT TemplateID tid, Name FROM $G.Shop_Goods WHERE CategoryID = $cat
        ORDER BY Attack + Defence + Agility + Luck + Property2 + Property3 DESC, Quality DESC, TemplateID DESC LIMIT 1");
    if ($r) {
        $petEquips[] = ['eqType' => $type, 'eqTemplateID' => (int) $r[0]['tid'], 'name' => $r[0]['Name']];
    }
}
$moeExp = (int) one("SELECT Exp FROM $G.Pet_Moe_Property WHERE Level = ?", [MOE_LEVEL]);

$totem = (int) one("SELECT MAX(ID) FROM $G.Totem_Info");
$spirits = array_map('intval', array_column(q("SELECT DISTINCT FightSpiritID FROM $G.Fight_Spirit_Templatelist ORDER BY 1"), 'FightSpiritID'));
$vipExp = explode('|', (string) one("SELECT Value FROM $G.Server_Config WHERE Name = 'VIPExpForEachLv'"));
$vipMax = (int) one("SELECT Value FROM $G.Server_Config WHERE Name = 'VIPMaxLevel'");
$gradeGP = (int) one("SELECT GP FROM $G.LevelInfo WHERE Grade = ?", [GRADE]);
$cultivateGP = (int) one("SELECT GP FROM $G.exerciseinfo WHERE Grage = ?", [CULTIVATE_LEVEL]);

// ---------------------------------------------------------------- pet maths (Game.Logic/PetMgr.cs)
/** PetMgr.CreatePet with the highest grows, then UpdateEvolutionPet to $level with the highest evolution rolls. */
function make_pet(array $base, array $final, int $level): array
{
    // CreatePet: rd.Next(High / (1.7 - star), High - (int)(High / 17.1)), so at most the upper bound - 1;
    // BloodGrow divides that int by 10 (integer division)
    $top = fn(int $high) => $high - (int) floor($high / 17.1) - 1;
    $pet = [
        'BloodGrow' => intdiv($top((int) $base['HighBlood']), 10),
        'AttackGrow' => $top((int) $base['HighAttack']),
        'DefenceGrow' => $top((int) $base['HighDefence']),
        'AgilityGrow' => $top((int) $base['HighAgility']),
        'LuckGrow' => $top((int) $base['HighLuck']),
        'Level' => 1,
    ];
    build_prop($pet);
    $basePet = $pet + ['TemplateID' => (int) $base['TemplateID'], 'Name' => $base['Name']];
    // UpdateEvolution: template ending in 1 at level >= EvolutionLevel2 -> +2, evolved twice (timeLoop 2)
    $pet['Level'] = $level;
    $loops = $level >= 50 ? 2 : ($level >= 30 ? 1 : 0);
    for ($i = 0; $i < $loops; $i++) {
        [, $grow] = evolution_arr($pet, $final);
        $min = $final['RareLevel'] * 0.1;
        foreach (['BloodGrow', 'AttackGrow', 'DefenceGrow', 'AgilityGrow', 'LuckGrow'] as $j => $k) {
            if ($min < $grow[$j]) {
                $pet[$k] += (int) ($grow[$j] * 10);   // GetRandomDouble(min, max): the top of the range
            }
        }
    }
    $templateId = $loops === 2 ? (int) $final['TemplateID'] : (int) $base['TemplateID'] + $loops;
    build_prop($pet);
    return $pet + ['TemplateID' => $templateId, 'Name' => $final['Name'], 'KindID' => (int) $base['KindID'],
        'base' => $basePet];
}
function added(int $grade, array $arr): array
{
    $out = [$arr[0] * 2 ** ($grade - 1)];
    for ($i = 1; $i < 5; $i++) {
        $out[] = $arr[$i] * 1.5 ** ($grade - 1);
    }
    return $out;
}
/** UsersPetInfo.BuildProp */
function build_prop(array &$p): void
{
    $grow = [$p['BloodGrow'], $p['AttackGrow'], $p['DefenceGrow'], $p['AgilityGrow'], $p['LuckGrow']];
    $prop = [$p['BloodGrow'] * 10, $p['AttackGrow'], $p['DefenceGrow'], $p['AgilityGrow'], $p['LuckGrow']];
    [$g1, $g2, $g3] = [added(1, $grow), added(2, $grow), added(3, $grow)];
    $lv = $p['Level'];
    for ($i = 0; $i < 5; $i++) {
        if ($lv < 30) {
            $v = $prop[$i] + ($lv - 1) * $g1[$i];
        } elseif ($lv < 50) {
            $v = $prop[$i] + ($lv - 30) * $g2[$i] + 29 * $g1[$i];
        } else {
            $v = $prop[$i] + ($lv - 50) * $g3[$i] + 20 * $g2[$i] + 29 * $g1[$i];
        }
        $prop[$i] = (int) (ceil($v / 10) / 10);
    }
    [$p['Blood'], $p['Attack'], $p['Defence'], $p['Agility'], $p['Luck']] = $prop;
}
/** PetMgr.GetEvolutionPropArr */
function evolution_arr(array $p, array $t): array
{
    $cur = [$p['Blood'] * 100, $p['Attack'] * 100, $p['Defence'] * 100, $p['Agility'] * 100, $p['Luck'] * 100];
    $curGrow = [$p['BloodGrow'], $p['AttackGrow'], $p['DefenceGrow'], $p['AgilityGrow'], $p['LuckGrow']];
    $old = [$t['HighBlood'], $t['HighAttack'], $t['HighDefence'], $t['HighAgility'], $t['HighLuck']];
    $oldGrow = [$t['HighBloodGrow'], $t['HighAttackGrow'], $t['HighDefenceGrow'], $t['HighAgilityGrow'], $t['HighLuckGrow']];
    [$g1, $g2, $g3] = [added(1, $oldGrow), added(2, $oldGrow), added(3, $oldGrow)];
    $lv = $p['Level'];
    $prop = [];
    $grow = [];
    for ($i = 0; $i < 5; $i++) {
        if ($lv < 30) {
            [$v, $g] = [$old[$i] + (($lv - 1) * $g1[$i] - $cur[$i]), $g1[$i] - $curGrow[$i]];
        } elseif ($lv < 50) {
            [$v, $g] = [$old[$i] + (($lv - 30) * $g2[$i] + 29 * $g1[$i] - $cur[$i]), $g2[$i] - $curGrow[$i]];
        } else {
            [$v, $g] = [$old[$i] + (($lv - 50) * $g3[$i] + 20 * $g2[$i] + 29 * $g1[$i] - $cur[$i]), $g3[$i] - $curGrow[$i]];
        }
        $prop[] = ceil($v / 10) / 10;
        $grow[] = ceil($g / 10) / 10;
    }
    return [$prop, $grow];
}
/** PetMgr.UpdateSkillPet / GetPetSkillByKindID */
function pet_skills(int $kind, int $level): string
{
    global $G;
    $rows = $kind === 12
        ? q("SELECT SkillID, MinLevel, DeleteSkillIDs FROM $G.Pet_Skill_Template_Info WHERE (KindID = 11 AND SkillID < 363) OR KindID = 12")
        : q("SELECT SkillID, MinLevel, DeleteSkillIDs FROM $G.Pet_Skill_Template_Info WHERE KindID = ?", [$kind]);
    $ids = [];
    $del = [];
    foreach ($rows as $r) {
        if ($r['MinLevel'] >= 1 && $r['MinLevel'] <= $level) {
            $ids[] = (int) $r['SkillID'];
            foreach (explode(',', (string) $r['DeleteSkillIDs']) as $d) {
                if (trim($d) !== '') {
                    $del[] = (int) $d;
                }
            }
        }
    }
    foreach ($del as $d) {
        $k = array_search($d, $ids, true);
        if ($k !== false) {
            unset($ids[$k]);
        }
    }
    sort($ids);
    return implode('|', array_map(fn($id, $i) => "$id,$i", $ids, array_keys($ids)));
}

// ---------------------------------------------------------------- preview
if ($mode === 'preview') {
    echo "Vu khi (+" . STR_LEVEL . ", dat vang, hop thanh +" . COMPOSE . ", tiem nang +" . LATENT . "):\n";
    foreach ($weapons as $w) {
        echo "  {$w['why']}: {$w['Name']} (ID {$w['tid']}, ban vang {$w['gold']}: ST {$w['dmg']}, Cong {$w['a']}, Thu {$w['d']}, Nhanh {$w['ag']}, May {$w['l']})\n";
    }
    echo "Trang bi:\n";
    foreach ($equip as [$tid, $name, $place, $label]) {
        echo "  $label: $name (ID $tid, o $place)\n";
    }
    echo "Vu khi phu (+" . STR_LEVEL . "):\n";
    foreach ($seconds as $s) {
        echo "  {$s['Name']} (ID {$s['tid']}, chi so dac biet {$s['Property7']})\n";
    }
    echo "Chau bau: " . count($gems) . " loai, " . array_sum(array_column($gems, 2)) . " vien\n";
    echo "The bai: " . count($cards) . " the cap " . CARD_LEVEL . ", mac: " . implode(', ', array_column(array_slice($cards, 0, 5), 'Name')) . "\n";
    echo "Thu cung (cap $petLevel):\n";
    foreach ($pets as $p) {
        echo "  {$p['Name']} (ID {$p['TemplateID']}): Mau {$p['Blood']}, Cong {$p['Attack']}, Thu {$p['Defence']}, Nhanh {$p['Agility']}, May {$p['Luck']}\n";
    }
    echo "Trang bi thu cung: " . implode(', ', array_column($petEquips, 'name')) . "; manh hoa cap " . MOE_LEVEL . "\n";
    echo "Tiem nang +" . LATENT . " chi cho: " . implode(', ', LATENT_CATS) . " (cac mon khac khong co tiem nang)\n";
    echo "Tu luyen: cap " . CULTIVATE_LEVEL . " (GP $cultivateGP); Xu/Vang: " . MONEY_MAX . "\n";
    echo "Style: $styleString\n";
    echo "Vat to: $totem; chien hon: " . implode(', ', $spirits) . " cap " . SPIRIT_LEVEL . "; VIP $vipMax; cap nhan vat " . GRADE . "\n";
    exit(0);
}

// ---------------------------------------------------------------- create
if (!in_array($mode, ['create', 'recreate'], true)) {
    fwrite(STDERR, "Dung: preview | create|recreate TU DEN MATKHAU\n");
    exit(1);
}
/** Remove every row that belongs to an account so it can be created completely fresh. */
function delete_account(string $user): void
{
    $pdo = db();
    $uid = (int) one("SELECT UserID FROM Project_Player34.Sys_Users_Detail WHERE UserName = ? OR NickName = ?", [$user, $user]);
    $muid = (int) one("SELECT UserId FROM Db_Membership.Mem_Users WHERE LowerName = ?", [strtolower($user)]);
    $tables = q("SELECT col.TABLE_SCHEMA s, col.TABLE_NAME t, col.COLUMN_NAME c
        FROM information_schema.COLUMNS col
        JOIN information_schema.TABLES tab ON tab.TABLE_SCHEMA = col.TABLE_SCHEMA AND tab.TABLE_NAME = col.TABLE_NAME
        WHERE tab.TABLE_TYPE = 'BASE TABLE'
          AND ((col.TABLE_SCHEMA IN ('project_player34', 'project_game34') AND col.COLUMN_NAME = 'UserID')
            OR (col.TABLE_SCHEMA = 'db_membership' AND col.COLUMN_NAME IN ('UserId', 'UserID')))
        ORDER BY 1, 2");
    foreach ($tables as $r) {
        $id = stripos($r['s'], 'membership') !== false ? $muid : $uid;
        if ($id <= 0) {
            continue;
        }
        $pdo->prepare("DELETE FROM `{$r['s']}`.`{$r['t']}` WHERE `{$r['c']}` = ?")->execute([$id]);
    }
    // Mail uses Receiver/ReceiverID, not UserID, so clean it separately.
    $pdo->prepare("DELETE FROM Project_Player34.user_messages WHERE Receiver = ? OR ReceiverID = ?")
        ->execute([$user, $uid]);
    echo "$user: da xoa acc cu (UserID $uid, MemberID $muid)\n";
}
$from = (int) ($argv[2] ?? 1);
$to = (int) ($argv[3] ?? $from);
$pass = (string) ($argv[4] ?? '123');

$now = date('Y-m-d H:i:s');
$until = date('Y-m-d H:i:s', strtotime('+' . YEARS . ' years'));
$days = YEARS * 365;
$latent = implode(',', array_fill(0, 4, LATENT)) . ',0,0,0';

/** Holes of a template open (0 = empty) as the game opens them: hole i when StrengthenLevel >= its level (ItemInfo.OpenHole). */
function holes(string $hole, int $str): array
{
    $h = array_fill(0, 6, -1);
    foreach (explode('|', $hole) as $i => $part) {
        $x = explode(',', $part);
        if ($i < 6 && count($x) === 2 && (int) $x[1] !== -1 && ($i >= 4 || $str >= (int) $x[0])) {
            $h[$i] = 0;   // holes 5 and 6 open by their own level (OpenFiveSixHoleHandler)
        }
    }
    return $h;
}

$insertItem = function (int $uid, int $bag, int $place, int $tid, array $o = []) use ($now, $until, $days, $latent, $G): void {
    $t = q("SELECT CategoryID, Hole, CanStrengthen, CanCompose FROM $G.Shop_Goods WHERE TemplateID = ?", [$tid])[0];
    $str = $o['str'] ?? 0;
    $equip = $bag === 0;
    $h = $equip ? holes((string) $t['Hole'], $str) : array_fill(0, 6, -1);
    $compose = $equip && $t['CanCompose'] ? COMPOSE : 0;
    $canLatent = in_array((int) $t['CategoryID'], LATENT_CATS, true);   // chi cac mon duoc giu tiem nang +80
    $gold = !empty($o['gold']);
    db()->prepare("INSERT INTO Project_Player34.Sys_Users_Goods (UserID, BagType, TemplateID, Place, Count, IsJudge, Color, IsExist,
            StrengthenLevel, AttackCompose, DefendCompose, LuckCompose, AgilityCompose, Skin, IsBinds, IsUsed, BeginDate, ValidDate,
            Hole1, Hole2, Hole3, Hole4, Hole5, Hole6, Hole5Level, Hole6Level, isGold, goldValidDate, goldBeginTime,
            latentEnergyCurStr, latentEnergyNewStr, latentEnergyEndTime)
        VALUES (?, ?, ?, ?, ?, 1, '', 1, ?, ?, ?, ?, ?, '', 1, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$uid, $bag, $tid, $place, $o['count'] ?? 1, $str, $compose, $compose, $compose, $compose,
            $place < 31 && $equip ? 1 : 0, $now, $h[0], $h[1], $h[2], $h[3], $h[4], $h[5],
            $h[4] >= 0 ? HOLE_LEVEL : 0, $h[5] >= 0 ? HOLE_LEVEL : 0, $gold ? 1 : 0, $gold ? $days : 0, $now,
            $equip && $canLatent ? $latent : '0,0,0,0', $equip && $canLatent ? $latent : '0,0,0,0', $equip && $canLatent ? $until : $now]);
};

for ($n = $from; $n <= $to; $n++) {
    $user = "acc$n";
    if ($mode === 'recreate') {
        delete_account($user);
    }
    if (one("SELECT COUNT(*) FROM Db_Membership.Mem_Users WHERE LowerName = ?", [strtolower($user)])
        || one("SELECT COUNT(*) FROM $P.Sys_Users_Detail WHERE UserName = ? OR NickName = ?", [$user, $user])) {
        echo "$user: da co, bo qua\n";
        continue;
    }
    // 1. game account (Tank.Flash/auth/register.ashx: Mem_Users_CreateUser with md5 of the password)
    $pdo->prepare("CALL Db_Membership.Mem_Users_CreateUser(?, ?, ?, '', 1, 'MD5', ?, @uid, @rv)")
        ->execute([APP_NAME, $user, md5($pass), SEX === 1 ? 1 : 0]);
    // 2. character (BaseInterface.CreateLogin -> SP_Users_Active, then VisualizeRegister -> SP_Users_RegisterNotValidate)
    $pdo->prepare("CALL $P.SP_Users_Active(@id, 0, ',,,,,,', 0, 0, 0, 1, 1, 0, 0, ',,,,,,', 0, 0, ?, ?, ?, 1111111111, '127.0.0.1', '', '', @rv)")
        ->execute([$user, md5($pass), SEX === 1 ? 1 : 0]);
    $style = '7008,3158,6103,5160,1142';
    $gstyle = '7008,3244,6204,5276,1214';
    [$b, $g] = [explode(',', $style), explode(',', $gstyle)];
    $pdo->prepare("CALL $P.SP_Users_RegisterNotValidate(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', '', '', '', '', ?, 0, @rv)")
        ->execute(array_merge([$user, md5($pass), $user], $b, $g, [SEX]));
    $rv = one("SELECT @rv");
    $uid = (int) one("SELECT UserID FROM $P.Sys_Users_Detail WHERE UserName = ?", [$user]);
    if (!$uid || (string) $rv !== '0') {
        echo "$user: tao nhan vat loi (ma $rv)\n";
        continue;
    }

    $pdo->beginTransaction();
    try {
        // level, totem (Totem_Info: the last one), VIP (GamePlayer.AddExpVip / ContinousVIP)
        $pdo->prepare("UPDATE $P.Sys_Users_Detail SET Grade = ?, GP = ?, totemId = ?, Money = ?, Gold = ?, Style = ? WHERE UserID = ?")
            ->execute([GRADE, $gradeGP, $totem, MONEY_MAX, MONEY_MAX, $styleString, $uid]);
        $pdo->prepare("UPDATE $P.Sys_VIP_Info SET typeVIP = 2, VIPLevel = ?, VIPExp = ?, VIPExpireDay = ?, VIPLastdate = ? WHERE UserID = ?")
            ->execute([$vipMax, (int) $vipExp[min($vipMax, count($vipExp)) - 1], $until, $now, $uid]);

        // tu luyện (TEXP): max level from ExerciseInfo, all five stats at its GP requirement
        $pdo->prepare("INSERT INTO $P.Sys_Users_Texp (UserID, spdTexpExp, attTexpExp, defTexpExp, hpTexpExp, lukTexpExp,
                texpCount, texpTaskCount, texpTaskDate)
            VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?)
            ON DUPLICATE KEY UPDATE spdTexpExp = VALUES(spdTexpExp), attTexpExp = VALUES(attTexpExp),
                defTexpExp = VALUES(defTexpExp), hpTexpExp = VALUES(hpTexpExp), lukTexpExp = VALUES(lukTexpExp),
                texpCount = 0, texpTaskCount = 0, texpTaskDate = VALUES(texpTaskDate)")
            ->execute([$uid, $cultivateGP, $cultivateGP, $cultivateGP, $cultivateGP, $cultivateGP, $now]);

        // equipment: the starter items in the slots we fill go away
        $slots = array_merge([6, 15], array_column($equip, 2));
        $pdo->prepare("DELETE FROM $P.Sys_Users_Goods WHERE UserID = ? AND BagType = 0 AND Place IN (" . implode(',', $slots) . ")")->execute([$uid]);
        $bagPlace = max(31, (int) one("SELECT IFNULL(MAX(Place), 30) + 1 FROM $P.Sys_Users_Goods WHERE UserID = ? AND BagType = 0 AND Place >= 31", [$uid]));
        foreach ($weapons as $i => $w) {
            $insertItem($uid, 0, $i === 0 ? 6 : $bagPlace++, (int) $w['tid'], ['str' => STR_LEVEL, 'gold' => true]);
        }
        foreach ($equip as [$tid, , $place]) {
            $c = (int) one("SELECT CategoryID FROM $G.Shop_Goods WHERE TemplateID = ?", [$tid]);
            $can = (int) one("SELECT CanStrengthen FROM $G.Shop_Goods WHERE TemplateID = ?", [$tid]);
            $insertItem($uid, 0, $place, (int) $tid, ['str' => in_array($c, [1, 5], true) && $can ? STR_LEVEL : 0]);
        }
        foreach ($seconds as $i => $s) {
            $insertItem($uid, 0, $i === 0 ? 15 : $bagPlace++, (int) $s['tid'], ['str' => STR_LEVEL]);
        }

        // gems: every one goes directly into the prop bag; no mail attachments
        $propPlace = (int) one("SELECT IFNULL(MAX(Place), -1) + 1 FROM $P.Sys_Users_Goods WHERE UserID = ? AND BagType = 1", [$uid]);
        foreach ($gems as [$tid, , $count]) {
            for ($k = 0; $k < $count; $k++) {
                if ($propPlace >= PROP_BAG) {
                    throw new RuntimeException('Khong du cho trong tui do de chua tat ca chau bau');
                }
                $insertItem($uid, 1, $propPlace++, (int) $tid);
            }
        }

        // cards: all in the card bag (places 5..), the best 5 also in the card slots 0..4 (CardDataHandler: a copy with Count 0)
        $cardSql = $pdo->prepare("INSERT INTO $P.Sys_Users_Card (UserID, TemplateID, Place, Count, Attack, Defence, Agility, Luck,
                Guard, Damage, AttackReset, DefenceReset, AgilityReset, LuckReset, Level, CardGP, isFirstGet)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, 0)");
        foreach ($cards as $i => $c) {
            $row = [$uid, $c['tid'], 0, 0, $c['a'], $c['d'], $c['ag'], $c['l'], CARD_RESET, CARD_RESET, CARD_RESET, CARD_RESET, CARD_LEVEL, $cardGP];
            $row[2] = 5 + $i;
            $cardSql->execute($row);
            if ($i < 5) {
                $row[2] = $i;
                $cardSql->execute($row);
            }
        }

        // fight spirits (GamePlayer: 5 spirits, places 11,5,2,3,13), every part at the last level
        $pdo->prepare("DELETE FROM $P.Sys_User_Gemstone WHERE UserID = ?")->execute([$uid]);
        $spiritPlace = [100002 => 11, 100003 => 5, 100001 => 2, 100004 => 3, 100005 => 13];
        foreach ($spirits as $sid) {
            $pdo->prepare("INSERT INTO $P.Sys_User_Gemstone (UserID, FigSpiritId, FigSpiritIdValue, EquipPlace) VALUES (?, ?, ?, ?)")
                ->execute([$uid, $sid, SPIRIT_LEVEL . ',0,0|' . SPIRIT_LEVEL . ',0,1|' . SPIRIT_LEVEL . ',0,2', $spiritPlace[$sid] ?? 0]);
        }

        // pets, the first one carried, each wearing the best pet equipment; manh hoa (Sys_Eat_Pets) maxed
        $gpMax = (int) one("SELECT GP FROM $G.Pet_Level WHERE Level = ?", [$petLevel]);
        $eq = json_encode(array_map(fn($e) => ['eqType' => $e['eqType'], 'eqTemplateID' => $e['eqTemplateID'],
            'startTime' => date('Y-m-d\TH:i:s'), 'ValidDate' => 0], $petEquips));
        $skillEquip = '0,0|0,1|0,2|0,3|' . ($vipMax >= 7 ? '0,4' : '-1,4');   // PetMgr.ActiveEquipSkill(level >= 50)
        foreach ($pets as $i => $p) {
            $baseJson = json_encode(array_merge($p['base'], ['ID' => 0, 'UserID' => $uid, 'Place' => $i, 'Hunger' => 10000,
                'IsExit' => true, 'Damage' => 0, 'Guard' => 0, 'DamageGrow' => 0, 'GuardGrow' => 0]), JSON_UNESCAPED_UNICODE);
            $pdo->prepare("INSERT INTO $P.Sys_Users_Pet (TemplateID, Name, UserID, Attack, Defence, Luck, Agility, Blood, Damage, Guard,
                    AttackGrow, DefenceGrow, LuckGrow, AgilityGrow, BloodGrow, DamageGrow, GuardGrow, Level, GP, MaxGP, Hunger,
                    PetHappyStar, MP, IsEquip, Place, IsExit, Skill, SkillEquip, eQPets, BaseProp)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, 10000, 3, 0, ?, ?, 1, ?, ?, ?, ?)")
                ->execute([$p['TemplateID'], $p['Name'], $uid, $p['Attack'], $p['Defence'], $p['Luck'], $p['Agility'], $p['Blood'],
                    $p['AttackGrow'], $p['DefenceGrow'], $p['LuckGrow'], $p['AgilityGrow'], $p['BloodGrow'],
                    $petLevel, $gpMax, $gpMax, $i === 0 ? 1 : 0, $i, pet_skills($p['KindID'], $petLevel), $skillEquip, $eq, $baseJson]);
        }
        $pdo->prepare("DELETE FROM $P.Sys_Eat_Pets WHERE UserID = ?")->execute([$uid]);
        $pdo->prepare("INSERT INTO $P.Sys_Eat_Pets (UserID, weaponExp, weaponLevel, clothesExp, clothesLevel, hatExp, hatLevel) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $moeExp, MOE_LEVEL, $moeExp, MOE_LEVEL, $moeExp, MOE_LEVEL]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        echo "$user: loi, khong ghi do: " . $e->getMessage() . "\n";
        continue;
    }
    echo "$user: xong (UserID $uid, tat ca item trong tui, khong gui thu)\n";
}
