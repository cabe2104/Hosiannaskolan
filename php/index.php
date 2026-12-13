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

function html(string $s, int $status = 200): never { http_response_code($status); header('Content-Type: text/html; charset=utf-8'); echo $s; exit; }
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
    if ($path === '/galleri') html(view_galleri($ctx, $org_param($_GET['org'] ?? '')));
    if ($path === '/hosiannaskolan') html(view_org($ctx, 'hosianna'));
    if ($path === '/nkc') html(view_org($ctx, 'nkc'));

    // Ge en gåva: Swish-kod för vald organisation och belopp
    if ($path === '/ge') {
        $k = $org_param($_GET['org'] ?? '') ?: null;
        $raw = ($_GET['belopp'] ?? '') === 'other' ? ($_GET['annat'] ?? '') : ($_GET['belopp'] ?? '');
        $n = is_numeric($raw) ? (int) round((float) $raw) : 0;
        $amount = $k && $n >= 1 && $n <= 1000000 ? $n : null;
        $num = $k ? swish_digits(org($k)['swish']) : '';
        $qr = $amount && $num ? QR::svgDataUrl("C$num;$amount;Gåva;0") : null;
        html(view_gava($ctx, $k, $amount, $qr));
    }
    if ($path === '/gava' || $path === '/give') redirect('/ge', 301);

    if ($path === '/annonsera') redirect('/annonser' . (isset($_GET['forlang']) ? '?forlang=' . rawurlencode((string) $_GET['forlang']) : ''), 301);
    if ($path === '/annonser') {
        $renewAd = null;
        if (!empty($_GET['forlang'])) {
            foreach (DB::$d['ads'] as $a) if (($a['renewToken'] ?? '') === $_GET['forlang']) $renewAd = $a;
            if (!$renewAd) html(view_simple($ctx, t($lang, 'invalid_link'), '<p>' . t($lang, 'invalid_link_text') . ' <a href="/annonser">' . t($lang, 'new_order') . '</a>.</p>'));
        }
        html(view_annonser($ctx, $renewAd, null, ['org' => $org_param($_GET['org'] ?? '') ?: null]));
    }
    if (preg_match('#^/annonser(?:a)?/tack/([\w-]+)$#', $path, $m)) {
        sess();
        $i = find_index(DB::$d['ads'], $m[1]);
        $ad = $i !== null ? DB::$d['ads'][$i] : null;
        if (!$ad || (($_SESSION['lastOrder'] ?? null) !== $ad['id'] && empty($_SESSION['adminId']))) html(view_not_found($ctx), 404);
        $o = org($ad['org']);
        $qr = $ad['payment'] === 'swish' && $o['swish'] ? QR::svgDataUrl('C' . swish_digits($o['swish']) . ';' . $ad['price'] . ';Annons ' . $ad['orderNo'] . ';0') : null;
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

// ---------- Admin ----------
admin_routes($ctx, $method, $path);

html(view_not_found($ctx), 404);

// Beställning av annonsplats från det publika formuläret.
function order_ad(array $ctx): never
{
    $b = $_POST; $lang = $ctx['lang']; $s = DB::$d['settings'];
    $renewAd = null;
    if (!empty($b['renewToken'])) foreach (DB::$d['ads'] as $i => $a) if (($a['renewToken'] ?? '') === $b['renewToken']) { $renewAd = $a; $renewIdx = $i; }
    $pkg = null; foreach (DB::$d['packages'] as $p) if ($p['id'] === ($b['packageId'] ?? '') && !empty($p['active'])) $pkg = $p;
    $v = [
        'org' => ($b['org'] ?? '') === 'nkc' ? 'nkc' : 'hosianna',
        'company' => str($b['company'] ?? '', 120), 'contactName' => str($b['contactName'] ?? '', 120), 'email' => str($b['email'] ?? '', 160), 'phone' => str($b['phone'] ?? '', 40),
        'website' => str($b['website'] ?? '', 200), 'adText' => str($b['adText'] ?? '', 90), 'payment' => ($b['payment'] ?? '') === 'faktura' ? 'faktura' : 'swish',
        'orgNumber' => str($b['orgNumber'] ?? '', 20), 'invoiceAddress' => str($b['invoiceAddress'] ?? '', 300), 'invoiceRef' => str($b['invoiceRef'] ?? '', 80),
        'packageId' => (string) ($b['packageId'] ?? ''), 'startDate' => is_date($b['startDate'] ?? null) ? $b['startDate'] : today(),
    ];
    $error = null;
    if (!$pkg) $error = t($lang, 'err_package');
    elseif (!$v['company'] || !$v['contactName']) $error = t($lang, 'err_required');
    elseif (!is_email($v['email'])) $error = t($lang, 'err_email');
    elseif ($v['payment'] === 'swish' && !org($v['org'])['swish']) $error = t($lang, 'err_no_swish');
    elseif ($v['payment'] === 'faktura' && (!preg_match('/^\d{6}-?\d{4}$/', $v['orgNumber']) || !$v['invoiceAddress'])) $error = t($lang, 'err_invoice');
    if ($error) html(view_annonser($ctx, $renewAd, $error, $v), 400);

    $logo = $renewAd['logo'] ?? null;
    try {
        $f = upload_file($_FILES['logo'] ?? null);
        if ($f) $logo = save_image($f, true);
    } catch (Throwable) {
        html(view_annonser($ctx, $renewAd, t($lang, 'err_logo'), $v), 400);
    }

    $startDate = $v['startDate'] < today() ? today() : $v['startDate'];
    if ($renewAd) $startDate = $renewAd['endDate'] > today() ? $renewAd['endDate'] : today();

    $ad = ['id' => id(), 'orderNo' => next_order_no()] + $v + [
        'logo' => $logo, 'lang' => $lang, 'packageName' => $pkg['name'], 'months' => (int) $pkg['months'], 'price' => (int) $pkg['price'],
        'endDate' => add_months($startDate, (int) $pkg['months']), 'status' => 'ny', 'paid' => false, 'renewToken' => bin2hex(random_bytes(16)),
        'renewalOf' => $renewAd['id'] ?? null, 'reminderSentAt' => null, 'createdAt' => now_iso(), 'note' => '',
    ];
    $ad['startDate'] = $startDate;
    DB::$d['ads'][] = $ad;
    if ($renewAd) DB::$d['ads'][$renewIdx]['renewedBy'] = $ad['id'];
    DB::save();

    $o = org($ad['org']); $en = $lang === 'en'; $base = base_url();
    $payText = $ad['payment'] === 'swish'
        ? ($en ? "Pay by Swish to {$o['swish']} ({$o['name']}).\nAmount: {$ad['price']} SEK\nMessage: Annons {$ad['orderNo']}" : "Betala med Swish till {$o['swish']} ({$o['name']}).\nBelopp: {$ad['price']} kr\nMeddelande: Annons {$ad['orderNo']}")
        : ($en ? "We will send an invoice to {$ad['company']}, reg. no. {$ad['orgNumber']}. Payment terms {$s['invoiceDueDays']} days." : "Vi skickar en faktura till {$ad['company']}, org.nr {$ad['orgNumber']}. Betalningsvillkor {$s['invoiceDueDays']} dagar.");
    send_mail($ad['email'],
        $en ? "Thank you for your order – ad #{$ad['orderNo']}" : "Tack för er beställning – annons #{$ad['orderNo']}",
        $en ? "Hello {$ad['contactName']},\n\nThank you for supporting the rebuilding of {$o['name']}.\n\nOrder: #{$ad['orderNo']}\nCompany: {$ad['company']}\nPeriod: {$ad['startDate']} – {$ad['endDate']}\n\n$payText\n\nThe ad will be published on $base as soon as payment is registered.\n\nKind regards\n{$o['name']}"
            : "Hej {$ad['contactName']}!\n\nTack för att ni stödjer återuppbyggnaden av {$o['name']}.\n\nBeställning: #{$ad['orderNo']}\nFöretag: {$ad['company']}\nPeriod: {$ad['packageName']}, {$ad['startDate']} – {$ad['endDate']}\n\n$payText\n\nAnnonsen publiceras på $base så snart betalningen är registrerad.\n\nVarma hälsningar\n{$o['name']}");
    $notify = $s['notifyEmail'] ?: (owners()[0]['email'] ?? '');
    if ($notify) send_mail($notify,
        "Ny annonsbeställning #{$ad['orderNo']} – {$ad['company']} ({$o['name']}, {$ad['payment']})",
        "{$ad['company']} har beställt {$ad['packageName']} för {$ad['price']} kr till förmån för {$o['name']}.\nBetalning: {$ad['payment']}\nKontakt: {$ad['contactName']}, {$ad['email']}, {$ad['phone']}\n"
        . ($ad['payment'] === 'faktura' ? "Org.nr: {$ad['orgNumber']}\nFakturaadress: {$ad['invoiceAddress']}\nReferens: {$ad['invoiceRef']}\n" : '') . "\nHantera i admin: $base/admin");
    sess_start();
    $_SESSION['lastOrder'] = $ad['id'];
    redirect('/annonser/tack/' . $ad['id'], 303);
}
