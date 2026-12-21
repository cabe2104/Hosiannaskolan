<?php
// Vi bygger upp igen – Hosiannaskolan och Nordanstigs Kristna Center.
// Alla sidor går via den här filen (se .htaccess).

declare(strict_types=1);

require __DIR__ . '/app/core.php';
require __DIR__ . '/app/qr.php';
require __DIR__ . '/app/media.php';
require __DIR__ . '/app/mail.php';
require __DIR__ . '/app/content.php';
require __DIR__ . '/app/ads.php';
require __DIR__ . '/app/views.php';
require __DIR__ . '/app/admin.php';
require __DIR__ . '/app/stats.php';

// Adminpanelen skickar PUT och DELETE som POST med ett huvud, eftersom PHP bara
// läser uppladdade filer i POST och vissa webbhotell spärrar andra metoder.
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST' && in_array($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '', ['PUT', 'DELETE'], true)) $method = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($path !== '/' ) $path = rtrim($path, '/');

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_name('hs_sid');
session_save_path(DATA_DIR . '/sessions');
ini_set('session.gc_maxlifetime', '43200');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);

function html(string $s, int $status = 200): never { if ($status === 200 && isset($GLOBALS['path'])) stats_hit($GLOBALS['path']); http_response_code($status); header('Content-Type: text/html; charset=utf-8'); echo $s; exit; }
function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function redirect(string $url, int $code = 302): never { header('Location: ' . $url, true, $code); exit; }
// Sessionen öppnas bara när den behövs, så att vanliga besökare inte får någon kaka.
function sess(): void { if (session_status() !== PHP_SESSION_ACTIVE && isset($_COOKIE['hs_sid'])) session_start(); }
function sess_start(): void { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); }

$write = $method !== 'GET' && $method !== 'HEAD';
try {
    DB::open($write);
} catch (Throwable $e) {
    error_log((string) $e);
    html('<!DOCTYPE html><meta charset="utf-8"><title>Fel</title><p>Webbplatsen kunde inte läsa sina data. Kontrollera att mappen <code>data</code> finns och är skrivbar.</p>', 500);
}

// Språk: ?lang=en sparas i en kaka. Utan eget val blir det engelska på de
// domäner som står under Inställningar → Engelska domäner, annars svenska.
function bare_host(string $h): string
{
    $h = strtolower(trim($h));
    $h = preg_replace('#^https?://#', '', $h);
    $h = preg_replace('#[/:].*$#', '', $h);
    return preg_replace('/^www\./', '', $h);
}
function is_english_host(string $host): bool
{
    $list = array_filter(array_map('bare_host', preg_split('/[\s,;]+/', (string) (DB::$d['settings']['enDomains'] ?? ''))));
    return in_array(bare_host($host), $list, true);
}
$q = $_GET['lang'] ?? null;
$lang = in_array($_COOKIE['lang'] ?? '', ['sv', 'en'], true) ? $_COOKIE['lang'] : (is_english_host($_SERVER['HTTP_HOST'] ?? '') ? 'en' : 'sv');
if ($q === 'sv' || $q === 'en') {
    $lang = $q;
    setcookie('lang', $q, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true, 'secure' => $https]);
}
$qs = $_GET; unset($qs['lang']);
$ctx = ['lang' => $lang, 'path' => $path . ($qs ? '?' . http_build_query($qs) : '')];

set_exception_handler(function (Throwable $e) use ($ctx, $path) {
    error_log((string) $e);
    if (str_starts_with($path, '/api/')) json_out(['error' => $e instanceof UploadError ? $e->getMessage() : 'Något gick fel.'], $e instanceof UploadError ? 400 : 500);
    html(view_simple($ctx, 'Något gick fel', '<p>Försök igen om en stund.</p>'), 500);
});

bootstrap_owner();
if (DEMO && empty(DB::$d['demoSeeded'])) demo_seed();
if ($path !== '/cron') check_ads();

$org_param = fn($v) => in_array($v, ORGS, true) ? $v : '';

// ---------- Publika sidor ----------
if ($method === 'GET' || $method === 'HEAD') {
    if ($path === '/') html(view_home($ctx, $org_param($_GET['org'] ?? '')));
    if ($path === '/dagbok') redirect('/', 301);
    if (preg_match('#^/dagbok/([\w-]+)$#', $path, $m)) {
        sess();
        $i = find_index(DB::$d['posts'], $m[1]);
        $p = $i !== null ? DB::$d['posts'][$i] : null;
        if (!$p || (empty($p['published']) && empty($_SESSION['adminId']))) html(view_not_found($ctx), 404);
        html(view_post($ctx, $p));
    }
    if ($path === '/galleri' && !show_gallery()) redirect('/', 302);
    if ($path === '/galleri') html(view_galleri($ctx, $org_param($_GET['org'] ?? '')));
    if ($path === '/hosiannaskolan') html(view_org($ctx, 'hosianna'));
    if ($path === '/nkc') html(view_org($ctx, 'nkc'));

    // Ge en gåva: formuläret (organisation, belopp, betalsätt, e-post). Förval via ?org=…&belopp=…&satt=…
    if ($path === '/ge') {
        [$k, $amount, $method] = gift_params($_GET, $org_param, $lang);
        html(view_gava($ctx, ['org' => $k, 'amount' => $amount, 'method' => $method]));
    }
    // Betalningssidan efter formuläret: Swish-kod, bankgiro eller uppgifter för utlandsbetalning.
    // Länken finns också i mejlet till givaren (koden k skyddar sidan).
    if (preg_match('#^/ge/tack/(\w+)$#', $path, $m)) {
        $g = null; foreach (DB::$d['gifts'] as $x) if ($x['id'] === $m[1]) $g = $x;
        header('X-Robots-Tag: noindex');
        if (!$g || empty($g['token']) || !hash_equals((string) $g['token'], (string) ($_GET['k'] ?? ''))) html(view_not_found($ctx), 404);
        html(view_gift_pay($ctx, $g));
    }
    // Avsluta månadsmejlen. Med en giltig länk från mejlet räcker en knapp (sidan frågar först, eftersom
    // mejlprogram ibland öppnar länkar automatiskt). Annars skriver givaren in sin e-postadress.
    if (preg_match('#^/ge/avsluta(?:/(\w*))?$#', $path, $m)) {
        header('X-Robots-Tag: noindex');
        $g = gift_by_token($m[1] ?? '');
        html($g && !empty($g['monthly']) && empty($g['monthlyStoppedAt']) ? view_gift_stop($ctx, $g) : view_gift_stop_email($ctx));
    }
    if ($path === '/sponsorer' || $path === '/sponsors') html(view_sponsorer($ctx));
    if ($path === '/gava' || $path === '/give') redirect('/ge', 301);

    if ($path === '/annonsera') redirect('/annonser', 301);
    if ($path === '/annonser') html(view_annonser($ctx, null, null, ['org' => $org_param($_GET['org'] ?? '') ?: null]));
    // Dold sida för flergångsstödjare: länken kommer i mejlet efter x månader.
    // Koden plockas ut även om mejlprogrammet råkat få med ett tecken efter länken (punkt, mellanslag m.m.).
    if (preg_match('#^/stod(?:/([0-9A-Za-z]*).*)?$#', $path, $m)) {
        $tok = $m[1] ?? '';
        $ad = null; if ($tok !== '') foreach (DB::$d['ads'] as $a) if (($a['renewToken'] ?? '') === $tok && !empty($a['recurring'])) $ad = $a;
        header('X-Robots-Tag: noindex');
        if (!$ad && $tok === 'exempel') html(view_simple($ctx, t($lang, 'sample_link'), '<p>' . t($lang, 'sample_link_text') . '</p>'));
        if (!$ad) html(view_simple($ctx, t($lang, 'invalid_link'), '<p>' . t($lang, 'invalid_link_text') . ' <a href="/annonser">' . t($lang, 'new_order') . '</a>.</p>'), 404);
        if (!empty($ad['renewedBy'])) html(view_simple($ctx, t($lang, 'invalid_link'), '<p>' . t($lang, 'invalid_link_text') . ' <a href="/annonser">' . t($lang, 'new_order') . '</a>.</p>'));
        html(view_annonser($ctx, $ad, null, ['recurring' => true], 'stod'));
    }
    if (preg_match('#^/annonser(?:a)?/tack/([\w-]+)$#', $path, $m)) {
        sess();
        $i = find_index(DB::$d['ads'], $m[1]);
        $ad = $i !== null ? DB::$d['ads'][$i] : null;
        if (!$ad || (($_SESSION['lastOrder'] ?? null) !== $ad['id'] && empty($_SESSION['adminId']))) html(view_not_found($ctx), 404);
        $o = org($ad['org']);
        $qr = $ad['payment'] === 'swish' && $o['swish'] ? QR::svgDataUrl('C' . swish_digits($o['swish']) . ';' . $ad['price'] . ';' . pay_ref($ad['orderNo']) . ';0') : null;
        html(view_tack($ctx, $ad, $qr));
    }

    // Schemalagt jobb (valfritt): https://…/cron?key=<cron_key i config.php>
    if ($path === '/cron') {
        global $CONFIG;
        if (!$CONFIG['cron_key'] || !hash_equals((string) $CONFIG['cron_key'], (string) ($_GET['key'] ?? ''))) html('Nej', 403);
        check_ads(true);
        header('Content-Type: text/plain'); echo 'ok'; exit;
    }
}

if ($method === 'POST' && ($path === '/annonser' || $path === '/annonsera')) order_ad($ctx);
if ($method === 'POST' && $path === '/ge') register_gift($ctx, $org_param);
if ($method === 'POST' && preg_match('#^/ge/avsluta(?:/(\w*))?$#', $path, $m)) {
    $lang = $ctx['lang'];
    $done = fn(string $text) => html(view_simple($ctx, t($lang, 'gift_stop_done'), '<p>' . $text . '</p><p><a class="btn" href="/">' . t($lang, 'to_start') . '</a></p>'));
    // Med e-postadress: alla månadsgåvor med den adressen avslutas.
    if (isset($_POST['epost'])) {
        $email = mb_strtolower(trim(str($_POST['epost'], 160)));
        if (!is_email($email)) html(view_gift_stop_email($ctx, t($lang, 'err_email'), $email), 400);
        if (limited('giftstop:' . client_ip(), 10, 60)) html(view_gift_stop_email($ctx, t($lang, 'err_gift_busy'), $email), 429);
        $n = 0;
        foreach (DB::$d['gifts'] as $i => $x) if (!empty($x['monthly']) && empty($x['monthlyStoppedAt']) && mb_strtolower(trim((string) ($x['email'] ?? ''))) === $email) { DB::$d['gifts'][$i]['monthlyStoppedAt'] = now_iso(); $n++; }
        if ($n) DB::save();
        // Samma svar oavsett om adressen fanns, så att sidan inte avslöjar vilka som är givare.
        $done(t($lang, 'gift_stop_email_done', ['e' => '<strong>' . esc($email) . '</strong>']));
    }
    $g = gift_by_token($m[1] ?? '');
    if (!$g) html(view_gift_stop_email($ctx), 404);
    foreach (DB::$d['gifts'] as $i => $x) if ($x['id'] === $g['id']) DB::$d['gifts'][$i]['monthlyStoppedAt'] ??= now_iso();
    DB::save();
    $done(t($lang, 'gift_stop_done_text'));
}
function gift_by_token(string $tok): ?array
{
    if ($tok === '') return null;
    foreach (DB::$d['gifts'] as $x) if (($x['token'] ?? '') !== '' && hash_equals((string) $x['token'], $tok)) return $x;
    return null;
}

// ---------- Admin ----------
admin_routes($ctx, $method, $path);

html(view_not_found($ctx), 404);

// Organisation, belopp och sätt från gåvoformuläret. Utlandsbetalning finns bara på engelska.
function gift_params(array $q, callable $org_param, string $lang): array
{
    $k = $org_param($q['org'] ?? '') ?: null;
    $raw = ($q['belopp'] ?? '') === 'other' ? ($q['annat'] ?? '') : ($q['belopp'] ?? '');
    $raw = str_replace([' ', "\u{00A0}"], '', (string) $raw);
    $n = is_numeric($raw) ? (int) round((float) $raw) : 0;
    $method = in_array($q['satt'] ?? '', ['bankgiro', 'abroad'], true) ? $q['satt'] : 'swish';
    if ($method === 'abroad' && $lang !== 'en') $method = 'bankgiro';
    return [$k, $n >= 1 && $n <= 1000000 ? $n : null, $method];
}
// Gåvoformuläret skickas med POST. Gåvan sparas och givaren får betalningsinformationen
// på nästa sida och i ett mejl. Vill givaren synas på sidan Sponsorer meddelas admin och ekonomi,
// som kontrollerar att gåvan har kommit in.
function register_gift(array $ctx, callable $org_param): never
{
    $lang = $ctx['lang'];
    [$k, $amount, $method] = gift_params($_POST, $org_param, $lang);
    $v = ['org' => $k, 'amount' => $amount, 'method' => $method, 'name' => str($_POST['namn'] ?? '', 80), 'email' => str($_POST['epost'] ?? '', 160),
        'show' => truthy($_POST['visa'] ?? false), 'monthly' => truthy($_POST['manad'] ?? false), 'otherAmount' => ($_POST['belopp'] ?? '') === 'other'];
    $error = null;
    if (!$k) $error = t($lang, 'err_gift_org');
    elseif (!$amount) $error = t($lang, 'err_gift_amount');
    elseif (!is_email($v['email'])) $error = t($lang, 'err_email');
    elseif ($v['show'] && $v['name'] === '') $error = t($lang, 'err_gift_name');
    elseif (limited('gift:' . client_ip(), 20, 60)) $error = t($lang, 'err_gift_busy');
    if ($error) html(view_gava($ctx, $v, $error), 400);
    $gift = ['id' => id(), 'orderNo' => next_order_no(), 'type' => 'privatperson', 'org' => $k, 'amount' => $amount, 'method' => $method,
        'name' => $v['name'], 'email' => $v['email'], 'show' => $v['show'], 'monthly' => $v['monthly'], 'token' => bin2hex(random_bytes(16)),
        'status' => $v['show'] ? 'väntar' : 'registrerad', 'createdAt' => now_iso(), 'paidAt' => null, 'lang' => $lang];
    DB::$d['gifts'][] = $gift;
    DB::save();
    $m = gift_mail($gift, 'giftConfirmation');
    send_mail($gift['email'], $m['subject'], $m['text']);
    if ($gift['show']) {
        notify_admin_gift($gift);
        notify_economy(['gift' => true, 'orderNo' => $gift['orderNo'], 'company' => $gift['name'], 'contactName' => $gift['name'], 'price' => $amount, 'org' => $k, 'payment' => $method], 'paymentCheck');
    }
    redirect('/ge/tack/' . $gift['id'] . '?k=' . $gift['token'], 303);
}

// Beställning av sponsorpaket från det publika formuläret (även från /stod/<kod>).
function order_ad(array $ctx): never
{
    $b = $_POST; $lang = $ctx['lang']; $s = DB::$d['settings'];
    // Skydd mot dubbla beställningar: har samma formulär redan skickats visas den beställningen igen.
    sess_start();
    $nonce = preg_replace('/[^a-f0-9]/', '', (string) ($b['nonce'] ?? ''));
    if ($nonce !== '' && isset($_SESSION['orderNonces'][$nonce])) { $_SESSION['lastOrder'] = $_SESSION['orderNonces'][$nonce]; redirect('/annonser/tack/' . $_SESSION['orderNonces'][$nonce], 303); }
    $renewAd = null; $renewIdx = null;
    // Bara flergångsstödjare (från länken i mejlet) kan stödja igen med sina sparade uppgifter.
    if (!empty($b['renewToken'])) foreach (DB::$d['ads'] as $i => $a) if (($a['renewToken'] ?? '') === $b['renewToken'] && !empty($a['recurring']) && empty($a['renewedBy'])) { $renewAd = $a; $renewIdx = $i; }
    $mode = $renewAd ? 'stod' : '';
    $pkg = null; foreach (DB::$d['packages'] as $p) if ($p['id'] === ($b['packageId'] ?? '') && !empty($p['active'])) $pkg = $p;
    $big = $pkg && ad_tier($pkg) === 'stor';
    $hasLogo = $pkg && ad_tier($pkg) !== 'bas';
    $rawAmount = trim(str_replace([' ', "\u{00A0}"], '', (string) ($b['amount'] ?? '')));
    $v = [
        'org' => ($b['org'] ?? '') === 'nkc' ? 'nkc' : 'hosianna',
        'company' => str($b['company'] ?? '', 120), 'contactName' => str($b['contactName'] ?? '', 120), 'email' => str($b['email'] ?? '', 160), 'phone' => str($b['phone'] ?? '', 40),
        'website' => $big ? str($b['website'] ?? '', 200) : '', 'facebook' => $big ? str($b['facebook'] ?? '', 200) : '', 'instagram' => $big ? str($b['instagram'] ?? '', 200) : '',
        'adText' => $big ? (string) ($renewAd['adText'] ?? '') : '', 'payment' => ($b['payment'] ?? '') === 'faktura' ? 'faktura' : 'swish',
        'orgNumber' => str($b['orgNumber'] ?? '', 20), 'invoiceAddress' => str($b['invoiceAddress'] ?? '', 300), 'invoiceRef' => str($b['invoiceRef'] ?? '', 80), 'invoiceEmail' => str($b['invoiceEmail'] ?? '', 160),
        'packageId' => (string) ($b['packageId'] ?? ''),
        'recurring' => truthy($b['recurring'] ?? false), 'amount' => $rawAmount,
    ];
    $min = $pkg ? (int) $pkg['price'] : 0;
    // Tomt belopp: paketets pris. Ett högre belopp går bra, ett lägre inte.
    $amount = $rawAmount === '' ? $min : (ctype_digit($rawAmount) ? (int) $rawAmount : -1);
    $error = null;
    if (!$pkg) $error = t($lang, 'err_package');
    elseif ($rawAmount === '' && $min <= 0) $error = t($lang, 'err_amount_required');
    elseif ($amount < 0 || $amount > 1000000) $error = t($lang, 'err_amount');
    elseif ($amount < max(1, $min)) $error = $min > 0 ? t($lang, 'err_amount_min', ['p' => kr($min, $lang)]) : t($lang, 'own_amount_req') . '.';
    elseif (!$v['company'] || !$v['contactName']) $error = t($lang, 'err_required');
    elseif (strlen(org_key($v['orgNumber'])) < 6) $error = t($lang, 'err_org_number');
    elseif (!is_email($v['email'])) $error = t($lang, 'err_email');
    elseif ($v['payment'] === 'swish' && !org($v['org'])['swish']) $error = t($lang, 'err_no_swish');
    elseif ($v['payment'] === 'faktura' && (!preg_match('/^\d{6}-?\d{4}$/', $v['orgNumber']) || !$v['invoiceAddress'])) $error = t($lang, 'err_invoice');
    elseif ($v['payment'] === 'faktura' && !is_email($v['invoiceEmail'])) $error = t($lang, 'err_invoice_email');
    if ($error) html(view_annonser($ctx, $renewAd, $error, $v, $mode), 400);

    $logo = $renewAd['logo'] ?? null;
    // Har företaget beställt förut används den logga de redan har, om de inte laddar upp en ny.
    if (!$logo) foreach (array_reverse(DB::$d['ads']) as $a) if (org_key($a['orgNumber'] ?? '') === org_key($v['orgNumber']) && !empty($a['logo'])) { $logo = $a['logo']; break; }
    try {
        $f = upload_file($_FILES['logo'] ?? null);
        if ($f && $hasLogo) $logo = save_image($f, true);
    } catch (Throwable) {
        html(view_annonser($ctx, $renewAd, t($lang, 'err_logo'), $v, $mode), 400);
    }


    unset($v['amount']);
    $ad = ['id' => id(), 'orderNo' => next_order_no()] + $v + [
        'logo' => $logo, 'lang' => $lang, 'tier' => ad_tier($pkg), 'packageName' => $pkg['name'], 'price' => $amount, 'minPrice' => $min,
        'endDate' => null, 'status' => 'ny', 'paid' => false, 'renewToken' => bin2hex(random_bytes(16)),
        'renewalOf' => $renewAd['id'] ?? null, 'recurringSentAt' => null, 'createdAt' => now_iso(), 'note' => '',
    ];
    $ad['startDate'] = null; // sätts den dag annonsen publiceras (när betalningen har kommit)
    // Är företaget redan flergångsstödjare fortsätter det att vara det, så att stödmejlen fortsätter.
    if (!$ad['recurring']) foreach (DB::$d['ads'] as $a) if (!empty($a['recurring']) && ($a['status'] ?? '') !== 'avböjd' && strlen(org_key($ad['orgNumber'])) >= 6 && org_key($a['orgNumber'] ?? '') === org_key($ad['orgNumber'])) { $ad['recurring'] = true; break; }
    DB::$d['ads'][] = $ad;
    if ($renewAd) DB::$d['ads'][$renewIdx]['renewedBy'] = $ad['id'];
    // En ny beställning från samma företag räknas som att de har stöttat igen: stödmejlen
    // för de tidigare beställningarna slutar, och den nya beställningen tar över.
    foreach (DB::$d['ads'] as $i => $a) if ($a['id'] !== $ad['id'] && empty($a['renewedBy']) && org_key($a['orgNumber'] ?? '') === org_key($ad['orgNumber'])) DB::$d['ads'][$i]['renewedBy'] = $ad['id'];
    DB::save();

    // Orderbekräftelsen byggs från mallen under Admin → Utskick.
    $m = reminder_mail($ad, null, 'orderConfirmation');
    send_mail($ad['email'], $m['subject'], $m['text']);
    notify_admin($ad);
    // Faktura: ekonomi får beställningen för att skapa fakturan. Swish: ekonomi ska kontrollera inbetalningen.
    if ($ad['payment'] === 'faktura') notify_economy($ad, 'economy');
    else notify_economy($ad, 'paymentCheck');
    sess_start();
    $_SESSION['lastOrder'] = $ad['id'];
    if ($nonce !== '') $_SESSION['orderNonces'] = array_slice([$nonce => $ad['id']] + ($_SESSION['orderNonces'] ?? []), 0, 20, true);
    redirect('/annonser/tack/' . $ad['id'], 303);
}

// Mejl till den som hanterar beställningar (Inställningar → E-post för nya beställningar).
function notify_admin(array $ad): void
{
    $to = admin_notify_to();
    if (!$to) return;
    $o = org($ad['org']); $base = base_url();
    $pay = $ad['payment'] === 'faktura' ? 'faktura' : 'Swish';
    send_mail($to,
        "Ny beställning att hantera: " . pay_ref($ad['orderNo']) . " {$ad['company']}",
        "Hej!\n\nDet har kommit en ny beställning på webbplatsen som behöver hanteras.\n\n"
        . "Företag: {$ad['company']}\nPaket: {$ad['packageName']}\nBelopp: " . kr($ad['price'], 'sv') . ($ad['price'] > ($ad['minPrice'] ?? 0) && ($ad['minPrice'] ?? 0) > 0 ? ' (frånpris ' . kr($ad['minPrice'], 'sv') . ')' : '') . "\nStödjer: {$o['name']}\nBetalning: $pay\n"
        . 'Flergångsstödjare: ' . (!empty($ad['recurring']) ? 'ja' : 'nej') . "\n"
        . "Kontakt: {$ad['contactName']}, {$ad['email']}" . ($ad['phone'] ? ", {$ad['phone']}" : '') . "\n"
        . ($ad['payment'] === 'faktura' ? "\nFaktura ska skickas till: {$ad['invoiceEmail']}\nOrg.nr: {$ad['orgNumber']}\nFakturaadress: {$ad['invoiceAddress']}\n" . ($ad['invoiceRef'] ? "Referens: {$ad['invoiceRef']}\n" : '') : '')
        . "\nBetalningen ska vara märkt " . pay_ref($ad['orderNo']) . ". Sök på numret i admin. När betalningen har kommit in klickar du på \"Betald – publicera\":\n$base/admin#ads\n");
}

// Mottagare för aviseringarna till admin. Tomt om det är samma adress som ekonomi:
// då räcker mejlet till ekonomi (mallarna under Utskick).
function admin_notify_to(): string
{
    $s = DB::$d['settings'];
    $to = trim((string) (($s['notifyEmail'] ?? '') ?: (owners()[0]['email'] ?? '')));
    $eco = trim((string) ($s['economyEmail'] ?? ''));
    return is_email($eco) && strcasecmp($to, $eco) === 0 ? '' : $to;
}

// Mejl till ekonomi (Inställningar → E-post till ekonomi). Texterna ändras under Admin → Utskick:
// "Mejl till ekonomi" (annonser med faktura) och "Kontrollera inbetalning" (Swish-annonser och gåvor som ska synas).
function notify_economy(array $ad, string $key): void
{
    $to = trim((string) (DB::$d['settings']['economyEmail'] ?? ''));
    if (!is_email($to)) return;
    $m = reminder_mail($ad, null, $key);
    send_mail($to, $m['subject'], $m['text']);
}

// Mejl till admin när en givare vill synas på sidan Sponsorer.
function notify_admin_gift(array $g): void
{
    $to = admin_notify_to();
    if (!$to) return;
    $ref = pay_ref($g['orderNo']);
    send_mail($to, "Ny givare att kontrollera: $ref {$g['name']}",
        "Hej!\n\n{$g['name']} har gett en gåva och vill synas på sidan Sponsorer.\n\n"
        . "Referens: $ref\nGåva till: " . org($g['org'])['name'] . "\nBelopp: " . kr($g['amount'], 'sv') . "\nBetalsätt: " . ($g['method'] === 'bankgiro' ? 'bankgiro' : ($g['method'] === 'abroad' ? 'banköverföring från utlandet (IBAN)' : 'Swish')) . "\n\n"
        . "Leta efter meddelandet \"$ref\" i banken. När gåvan har kommit in klickar du på \"Gåvan har kommit – visa\":\n" . base_url() . "/admin#gifts\n");
}
