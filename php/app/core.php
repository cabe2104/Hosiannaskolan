<?php
// Grunden: inställningar, databasen (en JSON-fil), språk och hjälpfunktioner.

declare(strict_types=1);
date_default_timezone_set('Europe/Stockholm');
mb_internal_encoding('UTF-8');

define('ROOT', dirname(__DIR__));
$CONFIG = array_merge(
    ['admin_email' => '', 'admin_password' => '', 'data_dir' => ROOT . '/data', 'cron_key' => ''],
    is_file(ROOT . '/config.php') ? (array) require ROOT . '/config.php' : []
);
// Utan config.php (t.ex. testversionen på Render) läses uppgifterna från miljövariabler.
foreach (['admin_email' => 'ADMIN_EMAIL', 'admin_password' => 'ADMIN_PASSWORD', 'cron_key' => 'CRON_KEY'] as $k => $env)
    if ($CONFIG[$k] === '' && getenv($env) !== false) $CONFIG[$k] = (string) getenv($env);
// Testversion (DEMO=1): inga mejl skickas, e-postinställningarna är låsta och ett demokonto finns.
define('DEMO', in_array(getenv('DEMO'), ['1', 'true'], true));
const DEMO_USER = 'demo';
const DEMO_PASS = 'hosianna-demo';
define('DATA_DIR', rtrim($CONFIG['data_dir'], '/\\'));
define('UPLOAD_DIR', ROOT . '/uploads');
const ORGS = ['hosianna', 'nkc'];
const SCHEMA = 19; // höjs när migrate() får nya steg

// Mapparna skapas vid första start. data/ får aldrig visas på webben.
foreach ([DATA_DIR, DATA_DIR . '/sessions', UPLOAD_DIR] as $dir) if (!is_dir($dir)) mkdir($dir, 0775, true);
if (!is_file(DATA_DIR . '/.htaccess')) file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\nDeny from all\n");

function id(): string { return bin2hex(random_bytes(8)); }
function now_iso(): string { return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'); } // med millisekunder
function today(): string { return date('Y-m-d'); }

// ---------- Databasen ----------
// Allt innehåll ligger i data/db.json. En låsfil gör att två samtidiga
// ändringar inte skriver över varandra.
final class DB
{
    public static array $d = [];
    private static $lock = null;
    private static bool $write = false;
    const FILE = DATA_DIR . '/db.json';

    public static function open(bool $write): void
    {
        self::$lock = fopen(DATA_DIR . '/db.lock', 'c');
        flock(self::$lock, $write ? LOCK_EX : LOCK_SH);
        self::$write = $write;
        self::load();
    }
    // Byt till skrivlås mitt i en läsning (t.ex. när påminnelser ska skickas).
    public static function upgrade(): void
    {
        if (self::$write) return;
        flock(self::$lock, LOCK_UN);
        flock(self::$lock, LOCK_EX);
        self::$write = true;
        self::load();
    }
    private static function load(): void
    {
        if (is_file(self::FILE)) {
            $d = json_decode((string) file_get_contents(self::FILE), true);
            if (!is_array($d)) throw new RuntimeException('Databasfilen data/db.json kunde inte läsas.');
            // Äldre data uppdateras och sparas en gång, så att t.ex. nya paket får fasta id.
            $old = ($d['schema'] ?? 0) < SCHEMA;
            if ($old && !self::$write) { self::upgrade(); return; }
            self::$d = migrate($d);
            if ($old) self::save();
        } else {
            if (!self::$write) { self::upgrade(); return; }
            self::$d = seed();
            self::save();
        }
    }
    public static function save(): void
    {
        // Ändringar måste göras efter upgrade(), annars kan de skriva över någon annans.
        if (!self::$write) throw new LogicException('DB::save utan skrivlås');
        $tmp = self::FILE . '.tmp';
        file_put_contents($tmp, json_encode(self::$d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($tmp, self::FILE);
    }
}

function seed_data(): array
{
    static $s = null;
    return $s ??= json_decode((string) file_get_contents(__DIR__ . '/seed.json'), true);
}
function seed_mail_templates(): array { return seed_data()['mailTemplates']; }

function seed(): array
{
    $s = seed_data();
    $s['settings']['baseUrl'] = '';
    $d = [
        'version' => 2, 'schema' => SCHEMA,
        'heroSlides' => array_map(fn($x) => ['id' => id()] + $x, $s['heroSlides']),
        'homeMedia' => $s['homeMedia'],
        'mailTemplates' => $s['mailTemplates'],
        'admins' => [],
        'settings' => $s['settings'],
        'packages' => array_map(fn($x) => ['id' => id()] + $x, $s['packages']),
        'sections' => [],
        'ads' => [], 'posts' => [], 'gifts' => [], 'mailLog' => [],
        'gallery' => array_map(fn($x) => ['id' => id()] + $x, $s['gallery']),
    ];
    // Texter och dagboksinlägg hämtas från mappen innehall/ (redigeras i GitHub).
    content_import($d);
    return $d;
}

// Fyller i det som saknas i äldre databaser, t.ex. en db.json som flyttats från Node-versionen.
function migrate(array $d): array
{
    $s = seed_data();
    foreach (['heroSlides' => [], 'admins' => [], 'packages' => [], 'sections' => [], 'ads' => [], 'posts' => [], 'gallery' => [], 'gifts' => [], 'mailLog' => []] as $k => $v) $d[$k] ??= $v;
    $d['homeMedia'] ??= $s['homeMedia'];
    $d['mailTemplates'] ??= $s['mailTemplates'];
    $d['settings'] = array_merge($s['settings'], $d['settings'] ?? []);
    $d['settings']['smtp'] = array_merge($s['settings']['smtp'], $d['settings']['smtp'] ?? []);
    foreach (ORGS as $o) $d['settings']['orgs'][$o] = array_merge($s['settings']['orgs'][$o], $d['settings']['orgs'][$o] ?? []);
    // Nya mejlmallar (t.ex. orderbekräftelsen och mejlet till ekonomi) läggs till med standardtexten.
    foreach ($s['mailTemplates'] as $k => $tpl) $d['mailTemplates'][$k] ??= $tpl;
    $old = (int) ($d['schema'] ?? 0);
    // Schema 4: tre paket (bas, mellan, stort) och flergångsmejl efter 6 månader. Gamla annonser behåller sina uppgifter.
    if (!array_filter($d['packages'], fn($p) => ($p['tier'] ?? '') === 'mellan')) $d['packages'] = array_map(fn($x) => ['id' => id()] + $x, $s['packages']);
    if ($old < 4 && (int) ($d['settings']['recurringMonths'] ?? 12) === 12) $d['settings']['recurringMonths'] = 6;
    foreach ($d['ads'] as &$a) if (!empty($a['paid']) && empty($a['paidAt'])) $a['paidAt'] = $a['createdAt'] ?? now_iso();
    unset($a);
    // Schema 5: galleriet får före/efter-bilder om det är tomt.
    if ($old < 5 && !$d['gallery']) $d['gallery'] = array_map(fn($x) => ['id' => id()] + $x, $s['gallery']);
    // Schema 6: annonser har ingen giltighetstid och påminnelsemejlet finns inte längre.
    if ($old < 6) {
        foreach ($d['ads'] as &$a) {
            if (($a['status'] ?? '') === 'utgången') $a['status'] = empty($a['renewedBy']) ? 'aktiv' : 'avslutad';
            unset($a['reminderSentAt'], $a['months']);
            $a['endDate'] = null;
        }
        unset($a);
        foreach ($d['packages'] as &$p) unset($p['months']);
        unset($p, $d['mailTemplates']['reminder'], $d['settings']['reminderDaysBefore']);
    }
    // Schema 7: ny gemensam nummerserie (branden 0001 …) för företag och synliga givare, i den ordning de kom in.
    if ($old < 7) {
        $all = [];
        foreach (['ads', 'gifts'] as $c) foreach ($d[$c] as $i => $x) $all[] = [$x['createdAt'] ?? '', $c, $i];
        sort($all);
        foreach ($all as $n => [, $c, $i]) $d[$c][$i]['orderNo'] = $n + 1;
    }
    // Schema 8: riktiga bankgiro- och Swishnummer, gemensam kontaktadress utan telefon, mejl till ekonomi.
    if ($old < 8) {
        $o = &$d['settings']['orgs'];
        $o['nkc']['bankgiro'] = '5790-8568'; $o['nkc']['swish'] = '123 238 97 24';
        $o['hosianna']['bankgiro'] = '5243-6318';
        foreach (ORGS as $k) { $o[$k]['email'] = 'efterbranden@hosiannaskolan.se'; $o[$k]['phone'] = ''; }
        unset($o);
        if (empty($d['settings']['economyEmail'])) $d['settings']['economyEmail'] = 'ekonomi@nkc.be';
    }
    // Schema 9: uppgifter för utlandsbetalning till NKC (visas i sidfoten).
    if ($old < 9) $d['settings']['orgs']['nkc']['international'] = "Account holder: Nordanstigs Kristna Cente, Bergevagen 7A, 82077 Gnarp, Sweden\nIBAN: SE0380000812990437413362\nBIC: SWEDSESS\nBank name: Halsinglands Sparbank\nBank address: Storgatan 28, Box 1202, 82415 Hudiksvall";
    // Schema 10: Hosiannaskolans Swishnummer.
    if ($old < 10) $d['settings']['orgs']['hosianna']['swish'] = '123 723 67 63';
    // Schema 11: skolan och kyrkan har samma byggnad, så galleriet har ett gemensamt före/efter-par.
    // Exempelparet "Byggnaden på Bergevägen" tas bort (bara om det är orört) och "Det som finns kvar" visas för båda.
    if ($old < 11) {
        $d['gallery'] = array_values(array_filter($d['gallery'], fn($g) => !(($g['before'] ?? '') === '/img/galleri/fore-1.jpg' && ($g['after'] ?? '') === '/img/galleri/efter-1.jpg')));
        foreach ($d['gallery'] as &$g) if (($g['after'] ?? '') === '/img/galleri/efter-2.jpg') $g['org'] = 'both';
        unset($g);
    }
    // Schema 14: tipset om skräpposten visas på tacksidan i stället för i mejlen (det lades i mejlen i schema 13),
    // och "Köp en annonsplats" heter "Beställ en annonsplats" i sidtexterna.
    if ($old < 14) {
        foreach (['orderConfirmation', 'recurring'] as $k) foreach (['body', 'body_en'] as $f) {
            $cur = $d['mailTemplates'][$k][$f] ?? '';
            $i = strrpos($cur, "\n\n────");
            if ($i !== false && str_contains(substr($cur, $i), '{avsändare}')) $d['mailTemplates'][$k][$f] = substr($cur, 0, $i);
        }
        array_walk_recursive($d['sections'], function (&$v) {
            if (is_string($v)) $v = str_replace(['Köp en annonsplats', 'Purchase an advertising space'], ['Beställ en annonsplats', 'Order an advertising space'], $v);
        });
    }
    // Schema 15: i mejlen till ekonomi heter referensnumret "Beställningsnr", och det ska inte stå på fakturan.
    // (Mallen "Kontrollera inbetalning" läggs till av seed-steget ovan.)
    if ($old < 15) foreach (['subject', 'body'] as $f) {
        $cur = $d['mailTemplates']['economy'][$f] ?? '';
        $d['mailTemplates']['economy'][$f] = str_replace(['Referensnummer:       {ordernummer}', '{ordernummer}'], ['Beställningsnr:       {beställningsnr}', '{beställningsnr}'], $cur);
    }
    if ($old < 16) migrate_home_blocks($d);
    // Schema 17: bilden i ett textblock visas under texten, utom startsidans text 2 (den enskilda bilden före texten).
    if ($old < 17) {
        $h = array_keys(array_filter($d['sections'], fn($x) => $x['page'] === 'home'));
        usort($h, fn($a, $b) => ($d['sections'][$a]['order'] ?? 0) <=> ($d['sections'][$b]['order'] ?? 0));
        if (isset($h[1]) && !empty($d['sections'][$h[1]]['image'])) $d['sections'][$h[1]]['imagePos'] ??= 'above';
    }
    // Schema 18: varje annons har en egen kod till stödlänken (/stod/<kod>).
    if ($old < 18) foreach ($d['ads'] as $i => $a) if (empty($a['renewToken'])) $d['ads'][$i]['renewToken'] = bin2hex(random_bytes(16));
    // Schema 19: tomma kanter runt befintliga loggor tas bort (nya loggor beskärs redan vid uppladdning).
    if ($old < 19) {
        $done = [];
        foreach ($d['ads'] as $i => $a) {
            $url = (string) ($a['logo'] ?? '');
            if ($url === '' || !str_starts_with($url, '/uploads/')) continue;
            if (!array_key_exists($url, $done)) {
                $done[$url] = null;
                try { if (is_file(UPLOAD_DIR . '/' . basename($url))) $done[$url] = save_image_path(UPLOAD_DIR . '/' . basename($url), true); }
                catch (Throwable $e) { error_log((string) $e); }
            }
            if ($done[$url]) $d['ads'][$i]['logo'] = $done[$url];
        }
        foreach ($done as $old_url => $new_url) if ($new_url) remove_image($old_url);
    }
    // YouTube-klipp stöds inte längre på startsidan.
    $d['schema'] = SCHEMA;
    foreach ($d['homeMedia'] as $k => $m) if (($m['type'] ?? '') === 'youtube') $d['homeMedia'][$k] = ['type' => 'image', 'src' => '', 'caption' => '', 'caption_en' => '', 'autoplay' => false];
    return $d;
}

// Schema 16: startsidans text delas i tre block (text 1 under bildspelet, text 2 före rutorna,
// resten efter företagen), och bilderna på plats 1 och 2 under Bildspel flyttas till block 2 och 3
// under Texter. Videor ligger kvar på sina platser. Texter som inte känns igen lämnas orörda.
function migrate_home_blocks(array &$d): void
{
    $idx = array_keys(array_filter($d['sections'], fn($x) => $x['page'] === 'home'));
    if (count($idx) === 1) {
        $i0 = $idx[0]; $x = $d['sections'][$i0];
        $sv = split_home_text((string) ($x['body'] ?? ''), 'Här hade barn', 'Nu står vi', 'Vi vill fortsätta');
        $en = trim((string) ($x['body_en'] ?? '')) === '' ? ['', '', ''] : split_home_text((string) $x['body_en'], 'This was where', 'We are now facing', 'We want to continue');
        if ($sv && $en) {
            $d['sections'][$i0]['body'] = $sv[0]; $d['sections'][$i0]['body_en'] = $en[0];
            foreach ([1, 2] as $n) $d['sections'][] = ['id' => id(), 'page' => 'home', 'order' => (int) ($x['order'] ?? 1) + $n, 'heading' => '', 'body' => $sv[$n], 'heading_en' => '', 'body_en' => $en[$n], 'image' => null];
        }
    }
    $secs = array_keys(array_filter($d['sections'], fn($x) => $x['page'] === 'home'));
    usort($secs, fn($a, $b) => ($d['sections'][$a]['order'] ?? 0) <=> ($d['sections'][$b]['order'] ?? 0));
    foreach (['a' => 1, 'b' => 2] as $slot => $n) {
        $m = $d['homeMedia'][$slot] ?? null;
        $to = $secs[$n] ?? null;
        if (!$m || ($m['type'] ?? '') !== 'image' || empty($m['src']) || $to === null || !empty($d['sections'][$to]['image'])) continue;
        $d['sections'][$to]['image'] = $m['src'];
        $d['sections'][$to]['imagePos'] = 'above';
        $d['homeMedia'][$slot] = ['type' => 'image', 'src' => '', 'caption' => '', 'caption_en' => '', 'autoplay' => false];
    }
}
// Delar texten i stycken: [stycken före $h, stycken $i till $w, stycken $h till $i och från $w]. Null om ordningen inte stämmer.
function split_home_text(string $body, string $h, string $i, string $w): ?array
{
    $p = preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $body)));
    $at = function (string $s) use ($p) { foreach ($p as $k => $q) if (str_starts_with(trim($q), $s)) return $k; return -1; };
    [$H, $I, $W] = [$at($h), $at($i), $at($w)];
    if ($H < 1 || $I <= $H || $W <= $I) return null;
    $j = fn(array $a) => implode("\n\n", array_map('trim', $a));
    return [$j(array_slice($p, 0, $H)), $j(array_slice($p, $I, $W - $I)), $j(array_merge(array_slice($p, $H, $I - $H), array_slice($p, $W)))];
}

// ---------- Språk ----------
function i18n(): array
{
    static $s = null;
    return $s ??= json_decode((string) file_get_contents(__DIR__ . '/i18n.json'), true);
}
function t(string $lang, string $key, array $vars = []): string
{
    $S = i18n();
    $s = $S[$lang][$key] ?? $S['sv'][$key] ?? $key;
    return preg_replace_callback('/\{(\w+)\}/', fn($m) => (string) ($vars[$m[1]] ?? ''), $s);
}
// Lokaliserat fält: heading_en om engelska och ifyllt, annars heading.
function L(string $lang, ?array $o, string $f): string
{
    if (!$o) return '';
    if ($lang === 'en' && !empty($o[$f . '_en'])) return (string) $o[$f . '_en'];
    return (string) ($o[$f] ?? '');
}
const MONTHS = [
    'sv' => ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'],
    'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
];
function fmt_date(string $lang, ?string $d): string
{
    if (!$d) return '';
    $ts = strtotime($d);
    if ($ts === false) return $d;
    return date('j', $ts) . ' ' . MONTHS[$lang === 'en' ? 'en' : 'sv'][(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}
function kr($n, string $lang = 'sv'): string
{
    $n = round((float) $n);
    return $lang === 'en' ? number_format($n, 0, '.', ',') . ' SEK' : number_format($n, 0, ',', "\u{00A0}") . ' kr';
}

// ---------- Hjälpfunktioner ----------
function esc($s): string { return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function str($v, int $max = 500): string { return mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max); }
function is_email(string $s): bool { return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $s); }
function is_date($s): bool { return is_string($s) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $s); }
function truthy($v): bool { return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on'; }
function add_months(string $date, int $m): string
{
    $d = new DateTimeImmutable($date);
    $day = (int) $d->format('j');
    $x = $d->modify('first day of this month')->modify("+$m months");
    $last = (int) $x->format('t');
    return $x->setDate((int) $x->format('Y'), (int) $x->format('n'), min($day, $last))->format('Y-m-d'); // 31 jan + 1 mån = 28/29 feb
}
function org(?string $k): array { $o = DB::$d['settings']['orgs']; return $o[$k] ?? $o['hosianna']; }
// Namnet som visas för en annons/gåva; 'both' = båda organisationerna (manuella annonser).
function org_name(?string $k, string $lang = 'sv'): string
{
    return $k === 'both' ? org('hosianna')['name'] . ($lang === 'en' ? ' and ' : ' och ') . org('nkc')['name'] : org($k)['name'];
}
function owners(): array { return array_values(array_filter(DB::$d['admins'], fn($a) => $a['role'] === 'owner' && $a['status'] === 'active')); }
// En gemensam nummerserie för företag och för givare som vill synas: 1, 2, 3 …
// Numret visas som "branden 0001" i beställningen, i Swish, på bankgiro/överföring och på fakturan.
function next_order_no(): int
{
    $m = 0;
    foreach (['ads', 'gifts'] as $c) foreach (DB::$d[$c] ?? [] as $x) $m = max($m, (int) ($x['orderNo'] ?? 0));
    return $m + 1;
}
const PAY_WORD = 'branden'; // meddelandet på alla gåvor och betalningar, så att de syns i bokföringen
function pay_ref($no): string { return (int) $no > 0 ? PAY_WORD . ' ' . str_pad((string) (int) $no, 4, '0', STR_PAD_LEFT) : PAY_WORD; }
// Webbplatsens adress för mejl och delningslänkar. Tom inställning = adressen besökaren använder.
function base_url(): string
{
    $u = rtrim((string) (DB::$d['settings']['baseUrl'] ?? ''), '/');
    if ($u !== '') return $u;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^\w.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host;
}
function find_index(array $list, ?string $id): ?int
{
    foreach ($list as $i => $x) if (($x['id'] ?? null) === $id) return $i;
    return null;
}
function &find_ref(string $coll, ?string $id): ?array
{
    $null = null;
    $i = find_index(DB::$d[$coll], $id);
    if ($i === null) return $null;
    return DB::$d[$coll][$i];
}
function remove_where(string $coll, callable $fn): void { DB::$d[$coll] = array_values(array_filter(DB::$d[$coll], fn($x) => !$fn($x))); }
function swish_digits(string $s): string { return preg_replace('/\D/', '', $s); }
