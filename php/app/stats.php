<?php
// Enkel besöksstatistik (Admin → Statistik). Inga kakor och ingen extern tjänst.
// Unika besökare räknas med en hash av IP-adress + webbläsare + ett slumpat salt som byts varje dag.
// Varken IP-adressen eller hashen sparas längre än dagen ut, så besökare kan inte följas mellan dagar.
// Allt sparas i data/stats.json, skilt från db.json.

const STATS_DAYS = 400;      // så länge dagssiffrorna sparas
const STATS_MAX_KEYS = 200;  // högst så många olika sidor/hänvisare per dag

function stats_skip(string $path): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return true;
    if (isset($_COOKIE['hs_sid'])) return true; // inloggade admins och den som just beställt
    if (preg_match('#^/(admin|api|stod|cron|annonser/tack|annonsera/tack|ge/tack|ge/avsluta)(/|$)#', $path)) return true;
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|php|java|headless|lighthouse|facebookexternalhit|whatsapp|scan/i', $ua)) return true;
    $purpose = strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''));
    return str_contains($purpose, 'prefetch');
}

function stats_hit(string $path): void
{
    try {
        if (stats_skip($path)) return;
        $f = @fopen(DATA_DIR . '/stats.json', 'c+');
        if (!$f) return;
        flock($f, LOCK_EX);
        $s = json_decode((string) stream_get_contents($f), true) ?: [];
        $day = today();
        if (($s['day'] ?? '') !== $day) { $s['day'] = $day; $s['salt'] = bin2hex(random_bytes(16)); $s['seen'] = []; }
        $id = substr(hash('sha256', $s['salt'] . '|' . client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
        $d = $s['days'][$day] ?? ['v' => 0, 'u' => 0, 'p' => [], 'r' => []];
        $d['v']++;
        if (empty($s['seen'][$id])) { $s['seen'][$id] = 1; $d['u']++; }
        $page = mb_substr($path, 0, 120);
        if (isset($d['p'][$page]) || count($d['p']) < STATS_MAX_KEYS) $d['p'][$page] = ($d['p'][$page] ?? 0) + 1;
        // Varifrån besökaren kom (bara andra webbplatser, t.ex. facebook.com).
        $ref = strtolower((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
        $ref = preg_replace('/^(www|m|l|lm)\./', '', $ref);
        $own = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($ref !== '' && $ref !== preg_replace('/^www\./', '', $own) && (isset($d['r'][$ref]) || count($d['r']) < STATS_MAX_KEYS)) $d['r'][$ref] = ($d['r'][$ref] ?? 0) + 1;
        $s['days'][$day] = $d;
        if (count($s['days']) > STATS_DAYS) { ksort($s['days']); $s['days'] = array_slice($s['days'], -STATS_DAYS, null, true); }
        ftruncate($f, 0); rewind($f);
        fwrite($f, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($f); flock($f, LOCK_UN); fclose($f);
    } catch (Throwable $e) { error_log((string) $e); }
}

// Sammanställning för admin: dag för dag, och mest besökta sidor och hänvisare för vald period.
function stats_summary(int $days): array
{
    $s = is_file(DATA_DIR . '/stats.json') ? (json_decode((string) file_get_contents(DATA_DIR . '/stats.json'), true) ?: []) : [];
    $all = $s['days'] ?? [];
    $list = []; $pages = []; $refs = [];
    $t = strtotime(today());
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', $t - $i * 86400);
        $d = $all[$date] ?? null;
        $list[] = ['date' => $date, 'views' => (int) ($d['v'] ?? 0), 'visitors' => (int) ($d['u'] ?? 0)];
        foreach ($d['p'] ?? [] as $k => $n) $pages[$k] = ($pages[$k] ?? 0) + $n;
        foreach ($d['r'] ?? [] as $k => $n) $refs[$k] = ($refs[$k] ?? 0) + $n;
    }
    arsort($pages); arsort($refs);
    $top = fn($a) => array_map(fn($k, $n) => ['key' => (string) $k, 'n' => $n], array_keys(array_slice($a, 0, 15, true)), array_slice($a, 0, 15, true));
    return ['days' => $list, 'pages' => $top($pages), 'referrers' => $top($refs), 'since' => $all ? min(array_keys($all)) : null];
}
