<?php
// Adminpanelen: inloggning, glömt lösenord och API:t som admin.js använder.
//
// Det finns ingen registrering och man kan inte ansöka om konto. Huvudadministratören skapas från
// admin_email och admin_password i config.php (eller med scripts/create-admin.php).
// Bara huvudadministratören lägger till fler konton (fliken Användare).

declare(strict_types=1);

function bootstrap_owner(): void
{
    global $CONFIG;
    $email = mb_strtolower(str($CONFIG['admin_email'], 160)); $pw = (string) $CONFIG['admin_password'];
    if (!$email || !$pw || owners()) return;
    DB::upgrade();
    if (owners()) return;
    $i = null; foreach (DB::$d['admins'] as $k => $a) if (mb_strtolower($a['email']) === $email) $i = $k;
    if ($i !== null) { DB::$d['admins'][$i]['role'] = 'owner'; DB::$d['admins'][$i]['status'] = 'active'; }
    else DB::$d['admins'][] = ['id' => id(), 'email' => $email, 'name' => '', 'hash' => password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]), 'role' => 'owner', 'status' => 'active', 'createdAt' => now_iso()];
    DB::save();
}

// Testversionen (DEMO=1): ett demokonto och några påhittade sponsorer och givare,
// så att sidan Sponsorer och adminpanelen går att prova direkt. Allt nollställs när
// Render startar om tjänsten (gratisnivån har ingen beständig disk).
function demo_seed(): void
{
    DB::upgrade();
    if (!empty(DB::$d['demoSeeded'])) return;
    $d = &DB::$d;
    $d['demoSeeded'] = true;
    foreach (ORGS as $k) {
        if (($d['settings']['orgs'][$k]['swish'] ?? '') === '') $d['settings']['orgs'][$k]['swish'] = '123 118 11 89'; // Swish testnummer
        if (($d['settings']['orgs'][$k]['bankgiro'] ?? '') === '') $d['settings']['orgs'][$k]['bankgiro'] = '000-0000';
    }
    $d['admins'][] = ['id' => id(), 'email' => DEMO_USER, 'name' => 'Demo', 'hash' => password_hash(DEMO_PASS, PASSWORD_BCRYPT, ['cost' => 10]), 'role' => 'admin', 'status' => 'active', 'createdAt' => now_iso()];
    $pkg = []; foreach ($d['packages'] as $p) $pkg[$p['tier'] ?? 'stor'] ??= $p;
    $ads = [
        ['Exempelbygg AB', 'stor', 'hosianna', 60000, 'Vi bygger Gnarp – tillsammans', 'https://example.com', 2],
        ['Påhittade Måleriet', 'mellan', 'nkc', 10000, '', '', 5],
        ['Testbolaget i Nordanstig', 'mellan', 'hosianna', 12000, '', '', 9],
        ['Demo Elektriska', 'bas', 'hosianna', 2500, '', '', 1],
        ['Fiktiva Fönster HB', 'bas', 'nkc', 3000, '', '', 12],
    ];
    foreach ($ads as [$company, $tier, $org, $price, $text, $web, $daysAgo]) {
        $p = $pkg[$tier] ?? ['id' => null, 'name' => $tier];
        $paid = gmdate('Y-m-d\TH:i:s.000\Z', time() - $daysAgo * 86400);
        $d['ads'][] = ['id' => id(), 'orderNo' => next_order_no(), 'org' => $org, 'company' => $company, 'contactName' => 'Demo', 'email' => '', 'phone' => '',
            'website' => $web, 'facebook' => $web ? 'https://facebook.com' : '', 'instagram' => '', 'adText' => $text, 'payment' => 'faktura', 'orgNumber' => '', 'invoiceAddress' => '', 'invoiceRef' => '', 'invoiceEmail' => '',
            'tier' => $tier, 'recurring' => $tier === 'stor', 'recurringSentAt' => null, 'packageId' => $p['id'], 'packageName' => $p['name'], 'price' => $price, 'minPrice' => (int) ($p['price'] ?? 0),
            'startDate' => date('Y-m-d', time() - $daysAgo * 86400), 'endDate' => null, 'status' => 'aktiv', 'paid' => true, 'paidAt' => $paid, 'lang' => 'sv',
            'renewToken' => bin2hex(random_bytes(16)), 'renewalOf' => null, 'createdAt' => $paid, 'note' => 'Påhittad sponsor i testversionen.', 'logo' => null];
    }
    foreach ([['Anna och Erik', 'hosianna', 500, 'visas', 1], ['Familjen Exempelsson', 'nkc', 1000, 'visas', 3], ['Maria', 'hosianna', 250, 'väntar', 0]] as [$name, $org, $amount, $status, $daysAgo]) {
        $at = gmdate('Y-m-d\TH:i:s.000\Z', time() - $daysAgo * 86400);
        $d['gifts'][] = ['id' => id(), 'orderNo' => next_order_no(), 'type' => 'privatperson', 'org' => $org, 'amount' => $amount, 'method' => 'swish', 'name' => $name, 'status' => $status, 'createdAt' => $at, 'paidAt' => $status === 'visas' ? $at : null, 'lang' => 'sv'];
    }
    DB::save();
}

// Enkel spärr mot många inloggningsförsök från samma adress.
function limited(string $key, int $max, int $minutes): bool
{
    $file = DATA_DIR . '/attempts.json';
    $all = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $now = time();
    $all = array_filter($all, fn($a) => $a['reset'] > $now);
    $a = $all[$key] ?? ['n' => 0, 'reset' => $now + $minutes * 60];
    $a['n']++;
    $all[$key] = $a;
    file_put_contents($file, json_encode($all));
    return $a['n'] > $max;
}
function clear_limit(string $key): void
{
    $file = DATA_DIR . '/attempts.json';
    if (!is_file($file)) return;
    $all = json_decode((string) file_get_contents($file), true) ?: [];
    unset($all[$key]);
    file_put_contents($file, json_encode($all));
}
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }

function current_admin(): ?array
{
    sess();
    $id = $_SESSION['adminId'] ?? null;
    if (!$id) return null;
    foreach (DB::$d['admins'] as $a) if ($a['id'] === $id && $a['status'] === 'active') return $a;
    return null;
}
function admin_index(string $id): ?int { return find_index(DB::$d['admins'], $id); }

function admin_login_page(array $ctx, ?string $error = null): string
{
    $none = !array_filter(DB::$d['admins'], fn($a) => $a['status'] === 'active');
    return view_simple($ctx, 'Logga in', '
    ' . ($none ? '<div class="notice">Ingen administratör är konfigurerad ännu. Fyll i <code>admin_email</code> och <code>admin_password</code> i <code>config.php</code> och ladda om sidan.</div>' : '') . '
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form method="post" action="/admin/login" class="login-form">
      <label class="field">E-post<input name="email" required autocomplete="username"></label>
      <label class="field">Lösenord<input name="password" type="password" required autocomplete="current-password"></label>
      <button class="btn" type="submit">Logga in</button>
    </form>
    <p class="muted small" style="margin-top:24px"><a href="/admin/glomt">Glömt lösenordet?</a></p>
    <p class="muted small">Behöver du ett konto? Kontakta huvudadministratören.</p>');
}

// ---------- Glömt lösenord ----------
// Ett mejl med en länk som gäller i en timme. Länkens kod sparas bara som hash.
const RESET_MINUTES = 60;
function admin_forgot_page(array $ctx, ?string $error = null, bool $sent = false): string
{
    if ($sent) return view_simple($ctx, 'Kolla din e-post', '<p>Om e-postadressen hör till ett konto har vi skickat en länk för att välja ett nytt lösenord. Länken gäller i en timme.</p><p class="muted small">Inget mejl? Kolla skräpposten, eller kontakta huvudadministratören.</p><p><a href="/admin">Till inloggningen</a></p>');
    return view_simple($ctx, 'Glömt lösenord', '
    <p>Skriv e-postadressen du loggar in med. Du får ett mejl med en länk där du väljer ett nytt lösenord.</p>
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form method="post" action="/admin/glomt" class="login-form">
      <label class="field">E-post<input name="email" type="email" required maxlength="160" autocomplete="username"></label>
      <button class="btn" type="submit">Skicka länk</button>
    </form>
    <p class="muted small" style="margin-top:24px"><a href="/admin">Tillbaka till inloggningen</a></p>');
}
function admin_reset_page(array $ctx, string $token, ?string $error = null): string
{
    return view_simple($ctx, 'Välj nytt lösenord', '
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form method="post" action="/admin/aterstall" class="login-form">
      <input type="hidden" name="t" value="' . esc($token) . '">
      <label class="field">Nytt lösenord (minst 10 tecken)<input name="password" type="password" required minlength="10" autocomplete="new-password"></label>
      <label class="field">Upprepa lösenordet<input name="password2" type="password" required minlength="10" autocomplete="new-password"></label>
      <button class="btn" type="submit">Spara lösenord</button>
    </form>');
}
// Kontot som en giltig återställningskod hör till, eller null.
function reset_index(string $token): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $h = hash('sha256', $token);
    foreach (DB::$d['admins'] as $i => $a)
        if ($a['status'] === 'active' && !empty($a['resetHash']) && hash_equals($a['resetHash'], $h) && (int) ($a['resetUntil'] ?? 0) > time()) return $i;
    return null;
}
function invalid_reset_page(array $ctx): string
{
    return view_simple($ctx, 'Länken gäller inte', '<p>Länken är för gammal eller har redan använts.</p><p><a href="/admin/glomt">Skicka en ny länk</a></p>');
}

function admin_asset_v(): string
{
    return asset_v() . substr(sha1((string) file_get_contents(__DIR__ . '/admin/admin.js') . (string) file_get_contents(__DIR__ . '/admin/admin.css')), 0, 6);
}

function admin_routes(array $ctx, string $method, string $path): void
{
    if ($path === '/admin' && $method === 'GET') {
        if (!current_admin()) html(admin_login_page($ctx));
        header('Cache-Control: no-store');
        html(str_replace('{{v}}', admin_asset_v(), (string) file_get_contents(__DIR__ . '/admin/admin.html')));
    }
    if ($path === '/admin/admin.js' && $method === 'GET') {
        if (!current_admin()) redirect('/admin');
        header('Content-Type: application/javascript; charset=utf-8'); header('Cache-Control: private, max-age=31536000');
        readfile(__DIR__ . '/admin/admin.js'); exit;
    }
    if ($path === '/admin/admin.css' && $method === 'GET') {
        header('Content-Type: text/css; charset=utf-8'); header('Cache-Control: public, max-age=31536000');
        readfile(__DIR__ . '/admin/admin.css'); exit;
    }
    if ($path === '/admin/login' && $method === 'POST') {
        if (limited('login:' . client_ip(), 8, 10)) html(admin_login_page($ctx, 'För många försök. Vänta tio minuter.'), 429);
        $login = mb_strtolower(str($_POST['email'] ?? '', 160));
        $u = null; foreach (DB::$d['admins'] as $a) if (mb_strtolower($a['email']) === $login) $u = $a;
        if (!$u || !password_verify((string) ($_POST['password'] ?? ''), $u['hash'])) html(admin_login_page($ctx, 'Fel e-post eller lösenord.'), 401);
        if ($u['status'] !== 'active') html(admin_login_page($ctx, 'Ditt konto väntar på att godkännas av huvudadministratören.'), 403);
        clear_limit('login:' . client_ip());
        // Gamla lösenord från Node-versionen ($2a$/$2b$) sparas om i PHP:s format.
        if (password_needs_rehash($u['hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
            DB::$d['admins'][admin_index($u['id'])]['hash'] = password_hash((string) $_POST['password'], PASSWORD_BCRYPT, ['cost' => 12]);
            DB::save();
        }
        sess_start();
        session_regenerate_id(true);
        $_SESSION['adminId'] = $u['id'];
        redirect('/admin', 303);
    }
    if ($path === '/admin/logout' && $method === 'POST') {
        sess();
        if (session_status() === PHP_SESSION_ACTIVE) { $_SESSION = []; session_destroy(); }
        setcookie('hs_sid', '', ['expires' => 1, 'path' => '/']);
        redirect('/', 303);
    }
    if ($path === '/admin/ansok') redirect('/admin'); // gamla länkar: man kan inte längre ansöka om konto
    if ($path === '/admin/glomt' && $method === 'GET') html(admin_forgot_page($ctx));
    if ($path === '/admin/glomt' && $method === 'POST') {
        if (limited('forgot:' . client_ip(), 5, 60)) html(admin_forgot_page($ctx, 'För många försök. Vänta en stund och försök igen.'), 429);
        $email = mb_strtolower(str($_POST['email'] ?? '', 160));
        if (!is_email($email)) html(admin_forgot_page($ctx, 'Skriv en giltig e-postadress.'), 400);
        // Samma svar oavsett om kontot finns, så att ingen kan ta reda på vilka adresser som har konto.
        foreach (DB::$d['admins'] as $i => $a) {
            if (mb_strtolower($a['email']) !== $email || $a['status'] !== 'active' || (DEMO && $a['email'] === DEMO_USER)) continue;
            $token = bin2hex(random_bytes(32));
            DB::$d['admins'][$i]['resetHash'] = hash('sha256', $token);
            DB::$d['admins'][$i]['resetUntil'] = time() + RESET_MINUTES * 60;
            DB::save();
            $hello = trim((string) ($a['name'] ?? '')) !== '' ? 'Hej ' . $a['name'] . '!' : 'Hej!';
            send_mail($a['email'], 'Välj ett nytt lösenord', "$hello\n\nNågon (förhoppningsvis du) har bett om ett nytt lösenord till adminpanelen.\n\nKlicka på länken för att välja ett nytt lösenord. Länken gäller i en timme och kan bara användas en gång:\n"
                . base_url() . '/admin/aterstall?t=' . $token . "\n\nHar du inte bett om detta kan du strunta i mejlet. Ditt lösenord är oförändrat.");
        }
        html(admin_forgot_page($ctx, null, true));
    }
    if ($path === '/admin/aterstall' && $method === 'GET') {
        $token = (string) ($_GET['t'] ?? '');
        header('Referrer-Policy: no-referrer');
        if (reset_index($token) === null) html(invalid_reset_page($ctx), 400);
        html(admin_reset_page($ctx, $token));
    }
    if ($path === '/admin/aterstall' && $method === 'POST') {
        if (limited('reset:' . client_ip(), 10, 60)) html(invalid_reset_page($ctx), 429);
        $token = (string) ($_POST['t'] ?? ''); $pw = (string) ($_POST['password'] ?? '');
        $i = reset_index($token);
        if ($i === null) html(invalid_reset_page($ctx), 400);
        if (strlen($pw) < 10) html(admin_reset_page($ctx, $token, 'Lösenordet måste vara minst 10 tecken.'), 400);
        if ($pw !== (string) ($_POST['password2'] ?? '')) html(admin_reset_page($ctx, $token, 'Lösenorden är inte likadana.'), 400);
        DB::$d['admins'][$i]['hash'] = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
        unset(DB::$d['admins'][$i]['resetHash'], DB::$d['admins'][$i]['resetUntil']);
        DB::save();
        html(view_simple($ctx, 'Lösenordet är sparat', '<p>Du kan nu logga in med ditt nya lösenord.</p><p><a class="btn" href="/admin">Logga in</a></p>'));
    }
    if (str_starts_with($path, '/api/admin/')) api_routes($method, substr($path, strlen('/api/admin')));
}

// ---------- API ----------
function body(): array
{
    static $b = null;
    if ($b !== null) return $b;
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) $b = json_decode((string) file_get_contents('php://input'), true) ?: [];
    else $b = $_POST;
    return $b;
}
function ok(array $extra = []): never { DB::save(); json_out(['ok' => true] + $extra); }
function not_found(): never { json_out(['error' => 'Hittades inte'], 404); }
function org_of($v): string { return $v === 'nkc' ? 'nkc' : 'hosianna'; }
function require_owner(array $me): void { if ($me['role'] !== 'owner') json_out(['error' => 'Bara huvudadministratören kan göra detta.'], 403); }
function file_field(string $name): ?array { return upload_file($_FILES[$name] ?? null); }
function idx_or_404(string $coll, string $id): int { $i = find_index(DB::$d[$coll], $id); if ($i === null) not_found(); return $i; }
function next_order(array $list, string $field = 'order'): int { $m = 0; foreach ($list as $x) $m = max($m, (int) ($x[$field] ?? 0)); return $m + 1; }

function api_routes(string $method, string $p): never
{
    $me = current_admin();
    if (!$me) json_out(['error' => 'Inte inloggad'], 401);
    if ($method !== 'GET' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'admin') json_out(['error' => 'Ogiltig begäran'], 403);
    if ($method !== 'GET' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && !str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'json')) json_out(['error' => TOO_BIG], 413);
    $b = body();
    $route = $method . ' ' . $p;
    $m = [];
    $is = function (string $pattern) use ($route, &$m): bool { return (bool) preg_match('#^' . $pattern . '$#', $route, $m); };
    $d = &DB::$d;

    if ($is('GET /stats')) json_out(stats_summary(in_array((int) ($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int) $_GET['days'] : 30));
    if ($is('GET /state')) {
        $isOwner = $me['role'] === 'owner';
        $settings = $d['settings'];
        $settings['smtp'] = $isOwner ? array_merge($settings['smtp'], ['pass' => $settings['smtp']['pass'] ? '********' : '']) : null;
        json_out([
            'me' => ['id' => $me['id'], 'email' => $me['email'], 'role' => $me['role']],
            'demo' => DEMO,
            'admins' => array_map(fn($a) => ['id' => $a['id'], 'email' => $a['email'], 'name' => $a['name'] ?? '', 'role' => $a['role'], 'status' => $a['status'], 'message' => $isOwner ? ($a['message'] ?? null) : null, 'createdAt' => $a['createdAt'] ?? ''], $d['admins']),
            'settings' => $settings,
            'heroSlides' => $d['heroSlides'], 'homeMedia' => (object) $d['homeMedia'], 'mailTemplates' => $d['mailTemplates'], 'packages' => $d['packages'], 'sections' => $d['sections'],
            'ads' => $d['ads'], 'gifts' => $d['gifts'], 'posts' => $d['posts'], 'gallery' => $d['gallery'], 'mailLog' => array_slice($d['mailLog'], 0, 100),
            'today' => today(),
            'content' => content_status(),
        ]);
    }

    // Texter
    if ($is('POST /sections')) {
        if (!in_array($b['page'] ?? '', PAGES, true)) json_out(['error' => 'Okänd sida'], 400);
        $x = ['id' => id(), 'page' => $b['page'], 'image' => save_image(file_field('image'))];
        apply_section($x, $b);
        $x['order'] = next_order(array_filter($d['sections'], fn($s) => $s['page'] === $b['page']));
        $d['sections'][] = $x; ok(['item' => $x]);
    }
    if ($is('PUT /sections/(\w+)')) {
        $i = idx_or_404('sections', $m[1]); $x = &$d['sections'][$i];
        if (($b['orderOnly'] ?? '') === '1') $x['order'] = (int) ($b['order'] ?? 0); else apply_section($x, $b);
        if ($f = file_field('image')) { remove_image($x['image'] ?? null); $x['image'] = save_image($f); }
        if (($b['removeImage'] ?? '') === '1') { remove_image($x['image'] ?? null); $x['image'] = null; }
        ok();
    }
    if ($is('DELETE /sections/(\w+)')) {
        $i = idx_or_404('sections', $m[1]); remove_image($d['sections'][$i]['image'] ?? null);
        array_splice($d['sections'], $i, 1); ok();
    }

    // Annonspaket
    if ($is('POST /packages')) { $x = ['id' => id()]; apply_package($x, $b); $d['packages'][] = $x; ok(['item' => $x]); }
    if ($is('PUT /packages/(\w+)')) { $i = idx_or_404('packages', $m[1]); apply_package($d['packages'][$i], $b); ok(); }
    if ($is('DELETE /packages/(\w+)')) { remove_where('packages', fn($x) => $x['id'] === $m[1]); ok(); }

    // Annonser (skapa/redigera manuellt)
    if ($is('POST /ads')) {
        $x = ['id' => id(), 'orderNo' => next_order_no(), 'org' => 'hosianna', 'company' => '', 'contactName' => '', 'email' => '', 'phone' => '', 'website' => '', 'facebook' => '', 'instagram' => '', 'adText' => '', 'payment' => 'faktura', 'orgNumber' => '', 'invoiceAddress' => '', 'invoiceRef' => '', 'invoiceEmail' => '', 'tier' => 'stor', 'recurring' => false, 'recurringSentAt' => null, 'packageName' => 'Manuell', 'price' => 0, 'startDate' => today(), 'endDate' => null, 'status' => 'aktiv', 'paid' => true, 'lang' => 'sv', 'renewToken' => bin2hex(random_bytes(16)), 'renewalOf' => null, 'createdAt' => now_iso(), 'note' => '', 'logo' => null];
        if ($err = apply_ad($x, $b)) json_out(['error' => $err], 400);
        if (!$x['company']) json_out(['error' => 'Ange företagsnamn.'], 400);
        if ($f = file_field('logo')) $x['logo'] = save_image($f, true);
        $d['ads'][] = $x; DB::save(); check_ads(true); json_out(['ok' => true, 'item' => $x]);
    }
    if ($is('PUT /ads/(\w+)')) {
        $i = idx_or_404('ads', $m[1]); $copy = $d['ads'][$i];
        if ($err = apply_ad($copy, $b)) json_out(['error' => $err], 400);
        // Publiceringsdagen blir startdag (räknas för stödmejlet), om inget annat datum anges.
        if ($copy['status'] === 'aktiv' && $d['ads'][$i]['status'] !== 'aktiv' && !is_date($b['startDate'] ?? null)) $copy['startDate'] = today();
        if (($copy['startDate'] ?? null) !== ($d['ads'][$i]['startDate'] ?? null)) { $copy['recurringSentAt'] = null; $copy['recurringLast'] = null; }
        if ($f = file_field('logo')) { remove_image($copy['logo'] ?? null); $copy['logo'] = save_image($f, true); }
        if (($b['removeLogo'] ?? '') === '1') { remove_image($copy['logo'] ?? null); $copy['logo'] = null; }
        // När ett nytt stöd från en flergångsstödjare publiceras ersätter det det förra.
        if ($copy['status'] === 'aktiv' && $d['ads'][$i]['status'] !== 'aktiv' && ($j = find_index($d['ads'], $copy['renewalOf'] ?? null)) !== null && $d['ads'][$j]['status'] === 'aktiv') $d['ads'][$j]['status'] = 'avslutad';
        $d['ads'][$i] = $copy; DB::save(); check_ads(true); json_out(['ok' => true]);
    }
    if ($is('DELETE /ads/(\w+)')) {
        $i = idx_or_404('ads', $m[1]); $x = $d['ads'][$i];
        $shared = false; foreach ($d['ads'] as $j => $a) if ($j !== $i && ($a['logo'] ?? null) === ($x['logo'] ?? null)) $shared = true;
        if (!$shared) remove_image($x['logo'] ?? null);
        array_splice($d['ads'], $i, 1); ok();
    }
    if ($is('POST /ads/(\w+)/remind')) {
        $i = idx_or_404('ads', $m[1]);
        if (empty($d['ads'][$i]['email'])) json_out(['error' => 'Annonsen saknar e-postadress.'], 400);
        if (empty($d['ads'][$i]['recurring'])) json_out(['error' => 'Stödmejlet går bara till flergångsstödjare.'], 400);
        $r = send_reminder($i); ok(['status' => $r['status'], 'sent' => !empty($d['ads'][$i]['recurringLast']['ok'])]);
    }

    // Gåvor från privatpersoner som vill synas på sidan Sponsorer
    if ($is('PUT /gifts/(\w+)')) {
        $i = idx_or_404('gifts', $m[1]); $x = &$d['gifts'][$i];
        if (isset($b['name'])) $x['name'] = str($b['name'], 80);
        if (isset($b['amount'])) $x['amount'] = max(0, (int) $b['amount']);
        if (!empty($b['org'])) $x['org'] = org_of($b['org']);
        if (array_key_exists('monthly', $b) && !truthy($b['monthly'])) $x['monthlyStoppedAt'] ??= now_iso(); // avsluta månadsmejlen
        if (in_array($b['status'] ?? '', ['väntar', 'visas', 'dold'], true)) {
            if ($b['status'] === 'visas' && empty($x['paidAt'])) $x['paidAt'] = now_iso();
            $x['status'] = $b['status'];
        }
        ok();
    }
    if ($is('POST /gifts')) {
        $x = ['id' => id(), 'orderNo' => next_order_no(), 'type' => 'privatperson', 'org' => org_of($b['org'] ?? ''), 'amount' => max(0, (int) ($b['amount'] ?? 0)), 'method' => 'manuell', 'name' => str($b['name'] ?? '', 80), 'status' => 'visas', 'createdAt' => now_iso(), 'paidAt' => now_iso(), 'lang' => 'sv'];
        if ($x['name'] === '') json_out(['error' => 'Ange ett namn.'], 400);
        $d['gifts'][] = $x; ok(['item' => $x]);
    }
    if ($is('DELETE /gifts/(\w+)')) { $i = idx_or_404('gifts', $m[1]); array_splice($d['gifts'], $i, 1); ok(); }

    // Mejlmallarna (stödmejl till flergångsstödjare): spara, återställ, förhandsgranska och testa
    $key = in_array($b['key'] ?? '', MAIL_KEYS, true) ? $b['key'] : 'recurring';
    if ($is('PUT /mail-template')) {
        $tpl = clean_tpl($b);
        if (!$tpl['subject'] || !$tpl['body']) json_out(['error' => 'Ämne och text på svenska måste fyllas i.'], 400);
        $d['mailTemplates'][$key] = $tpl; ok();
    }
    if ($is('POST /mail-template/reset')) { $d['mailTemplates'][$key] = seed_mail_templates()[$key]; ok(); }
    if ($is('POST /mail-template/preview') && in_array($key, GIFT_KEYS, true)) {
        $lang = ($b['lang'] ?? '') === 'en' ? 'en' : 'sv';
        $i = find_index($d['gifts'], $b['adId'] ?? null);
        $g = ($i !== null ? $d['gifts'][$i] : sample_gift()); $g['lang'] = $lang;
        $tpl = clean_tpl($b);
        json_out(['to' => ($g['email'] ?? '') ?: '(exempel)'] + gift_mail($g, $key, $tpl['subject'] ? $tpl : null));
    }
    if ($is('POST /mail-template/test') && in_array($key, GIFT_KEYS, true)) {
        $lang = ($b['lang'] ?? '') === 'en' ? 'en' : 'sv';
        $i = find_index($d['gifts'], $b['adId'] ?? null);
        $g = ($i !== null ? $d['gifts'][$i] : sample_gift()); $g['lang'] = $lang;
        $mm = gift_mail($g, $key);
        $r = send_mail($me['email'], '[Test] ' . $mm['subject'], $mm['text']);
        json_out(['ok' => true, 'status' => $r['status'], 'to' => $me['email']]);
    }
    if ($is('POST /mail-template/preview')) {
        $lang = ($b['lang'] ?? '') === 'en' ? 'en' : 'sv';
        $i = find_index($d['ads'], $b['adId'] ?? null);
        $ad = $i !== null ? $d['ads'][$i] : sample_ad($lang);
        $tpl = clean_tpl($b);
        $ad['lang'] = $lang;
        $to = in_array($key, ECONOMY_KEYS, true) ? (($d['settings']['economyEmail'] ?? '') ?: '(e-post till ekonomi saknas)') : (($ad['email'] ?? '') ?: '(exempel)');
        json_out(['to' => $to] + reminder_mail($ad, $tpl['subject'] ? $tpl : null, $key));
    }
    if ($is('POST /mail-template/test')) {
        $lang = ($b['lang'] ?? '') === 'en' ? 'en' : 'sv';
        $i = find_index($d['ads'], $b['adId'] ?? null);
        $ad = $i !== null ? $d['ads'][$i] : sample_ad($lang);
        $ad['lang'] = $lang;
        $mm = reminder_mail($ad, null, $key);
        $r = send_mail($me['email'], '[Test] ' . $mm['subject'], $mm['text']);
        json_out(['ok' => true, 'status' => $r['status'], 'to' => $me['email']]);
    }

    // Dagbok
    if ($is('POST /posts')) {
        $x = ['id' => id(), 'image' => null, 'createdAt' => now_iso()];
        apply_post($x, $b);
        if (!$x['title']) { remove_image($x['image']); json_out(['error' => 'Ange en rubrik.'], 400); }
        $d['posts'][] = $x; ok(['item' => $x]);
    }
    if ($is('PUT /posts/(\w+)')) {
        $i = idx_or_404('posts', $m[1]);
        if (($b['orderOnly'] ?? '') === '1') $d['posts'][$i]['order'] = (int) ($b['order'] ?? 0); else apply_post($d['posts'][$i], $b);
        ok();
    }
    if ($is('DELETE /posts/(\w+)')) { $i = idx_or_404('posts', $m[1]); remove_image($d['posts'][$i]['image'] ?? null); foreach ($d['posts'][$i]['images'] ?? [] as $src) remove_image($src); array_splice($d['posts'], $i, 1); ok(); }

    // Startbildspel med bilder från branden
    if ($is('POST /hero')) {
        $files = array_values(array_filter(upload_files($_FILES['images'] ?? null), 'is_image_file'));
        if (!$files) json_out(['error' => 'Välj minst en bild.'], 400);
        foreach ($files as $f) $d['heroSlides'][] = ['id' => id(), 'image' => save_image($f), 'caption' => str($b['caption'] ?? '', 200), 'caption_en' => str($b['caption_en'] ?? '', 200), 'order' => next_order($d['heroSlides'])];
        ok(['added' => count($files)]);
    }
    if ($is('PUT /hero/(\w+)')) {
        $i = idx_or_404('heroSlides', $m[1]); $x = &$d['heroSlides'][$i];
        if (($b['orderOnly'] ?? '') === '1') $x['order'] = (int) ($b['order'] ?? 0);
        else { $x['caption'] = str($b['caption'] ?? '', 200); $x['caption_en'] = str($b['caption_en'] ?? '', 200); }
        if (($f = file_field('image')) && is_image_file($f)) { remove_image($x['image']); $x['image'] = save_image($f); }
        ok();
    }
    if ($is('DELETE /hero/(\w+)')) { $i = idx_or_404('heroSlides', $m[1]); remove_image($d['heroSlides'][$i]['image']); array_splice($d['heroSlides'], $i, 1); ok(); }

    // Bild- eller videoplatserna på startsidan (a och b)
    if ($is('PUT /media/(\w+)')) {
        $slot = $m[1];
        if (!in_array($slot, ['a', 'b'], true)) json_out(['error' => 'Okänd plats'], 404);
        $mm = &$d['homeMedia'][$slot];
        $mm ??= ['type' => 'image', 'src' => '', 'caption' => '', 'caption_en' => '', 'autoplay' => false];
        if (($b['remove'] ?? '') === '1') { remove_image($mm['src']); $mm['type'] = 'image'; $mm['src'] = ''; ok(); }
        $type = in_array($b['type'] ?? '', ['image', 'video'], true) ? $b['type'] : ($mm['type'] === 'video' ? 'video' : 'image');
        $mm['caption'] = str($b['caption'] ?? '', 200); $mm['caption_en'] = str($b['caption_en'] ?? '', 200); $mm['autoplay'] = ($b['autoplay'] ?? '') === '1';
        $f = file_field('file');
        if ($f) {
            if ($type === 'video') { $src = save_video($f); }
            else { if (!is_image_file($f)) json_out(['error' => 'Välj en bildfil.'], 400); $src = save_image($f); }
            remove_image($mm['src']); $mm['type'] = $type; $mm['src'] = $src;
        } elseif ($type !== $mm['type']) json_out(['error' => $type === 'video' ? 'Välj en videofil.' : 'Välj en bild.'], 400);
        ok();
    }

    // Galleri
    if ($is('POST /gallery')) {
        $x = ['id' => id(), 'before' => null, 'after' => null];
        apply_gallery($x, $b);
        if (!$x['before'] && !$x['after']) json_out(['error' => 'Ladda upp minst en bild.'], 400);
        $d['gallery'][] = $x; ok(['item' => $x]);
    }
    if ($is('PUT /gallery/(\w+)')) { $i = idx_or_404('gallery', $m[1]); apply_gallery($d['gallery'][$i], $b); ok(); }
    if ($is('DELETE /gallery/(\w+)')) { $i = idx_or_404('gallery', $m[1]); remove_image($d['gallery'][$i]['before']); remove_image($d['gallery'][$i]['after']); array_splice($d['gallery'], $i, 1); ok(); }

    // Inställningar (bara huvudadministratören – här finns Swishnummer och e-postserver)
    if ($is('PUT /settings')) {
        require_owner($me);
        $s = &$d['settings'];
        foreach (['siteName', 'siteName_en', 'tagline', 'tagline_en', 'baseUrl', 'notifyEmail', 'economyEmail', 'enDomains'] as $k) if (isset($b[$k])) $s[$k] = str($b[$k], 300);
        if (isset($b['showTierLabel'])) $s['showTierLabel'] = truthy($b['showTierLabel']);
        if (isset($b['showGallery'])) $s['showGallery'] = truthy($b['showGallery']);
        if (isset($b['invoiceDueDays'])) $s['invoiceDueDays'] = max(0, (int) $b['invoiceDueDays'] ?: 30);
        if (isset($b['slideSeconds'])) $s['slideSeconds'] = min(30, max(2, (int) $b['slideSeconds'] ?: 5));
        if (isset($b['recurringMonths'])) $s['recurringMonths'] = min(60, max(1, (int) $b['recurringMonths'] ?: 6));
        if (isset($b['notifyEmail']) && $s['notifyEmail'] !== '' && !is_email($s['notifyEmail'])) json_out(['error' => 'E-post för nya beställningar är inte en giltig e-postadress.'], 400);
        if (isset($b['economyEmail']) && $s['economyEmail'] !== '' && !is_email($s['economyEmail'])) json_out(['error' => 'E-post till ekonomi är inte en giltig e-postadress.'], 400);
        foreach (ORGS as $k) if (isset($b['orgs'][$k]) && is_array($b['orgs'][$k])) {
            $o = $b['orgs'][$k];
            foreach (['name', 'website', 'email', 'phone', 'address', 'orgNumber', 'swish', 'bankgiro', 'facebook', 'instagram'] as $f) if (isset($o[$f])) $s['orgs'][$k][$f] = str($o[$f], 300);
            if (isset($o['international'])) $s['orgs'][$k]['international'] = str($o['international'], 1000);
        }
        if (isset($b['smtp']) && is_array($b['smtp']) && !DEMO) {
            $t = $b['smtp'];
            $s['smtp']['host'] = str($t['host'] ?? '', 200); $s['smtp']['port'] = (int) ($t['port'] ?? 0) ?: 587; $s['smtp']['secure'] = truthy($t['secure'] ?? false);
            $s['smtp']['user'] = str($t['user'] ?? '', 200); $s['smtp']['from'] = str($t['from'] ?? '', 200);
            if (!empty($t['pass']) && $t['pass'] !== '********') $s['smtp']['pass'] = trim((string) $t['pass']);
        }
        ok();
    }
    if ($is('POST /test-mail')) {
        require_owner($me);
        if (DEMO) json_out(['error' => 'Inte tillgängligt i testversionen.'], 403);
        // Testa med det som står i rutorna just nu (osparat), annars med de sparade uppgifterna.
        $cfg = null;
        if (isset($b['smtp']) && is_array($b['smtp'])) {
            $t = $b['smtp']; $saved = $d['settings']['smtp'];
            $cfg = ['host' => str($t['host'] ?? '', 200), 'port' => (int) ($t['port'] ?? 0) ?: 587, 'secure' => truthy($t['secure'] ?? false),
                    'user' => str($t['user'] ?? '', 200), 'from' => str($t['from'] ?? '', 200),
                    'pass' => (!empty($t['pass']) && $t['pass'] !== '********') ? trim((string) $t['pass']) : (string) ($saved['pass'] ?? '')];
        }
        $r = send_mail($me['email'], 'Testmejl från webbplatsen', 'Det här är ett testmejl. E-postinställningarna fungerar!', [], $cfg);
        json_out(['ok' => $r['status'] === 'skickat', 'status' => $r['status']]);
    }
    // Läs in texter och inlägg från mappen innehall/ igen
    if ($is('POST /content/import')) {
        require_owner($me);
        $r = content_import($d); ok(['report' => $r]);
    }

    // Administratörer: bara huvudadministratören lägger till, godkänner och tar bort.
    if ($is('POST /admins')) {
        require_owner($me);
        $email = mb_strtolower(str($b['email'] ?? '', 160)); $name = str($b['name'] ?? '', 120); $pw = (string) ($b['password'] ?? '');
        if (!is_email($email) || strlen($pw) < 10) json_out(['error' => 'Ange en giltig e-postadress och ett lösenord på minst 10 tecken.'], 400);
        foreach ($d['admins'] as $a) if (mb_strtolower($a['email']) === $email) json_out(['error' => 'E-postadressen finns redan.'], 400);
        $d['admins'][] = ['id' => id(), 'email' => $email, 'name' => $name, 'hash' => password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]), 'role' => 'admin', 'status' => 'active', 'createdAt' => now_iso()];
        ok();
    }
    if ($is('POST /admins/(\w+)/approve')) {
        require_owner($me);
        $i = idx_or_404('admins', $m[1]); $d['admins'][$i]['status'] = 'active'; DB::save();
        $x = $d['admins'][$i];
        send_mail($x['email'], 'Ditt administratörskonto är godkänt', "Hej {$x['name']}!\n\nDu kan nu logga in på " . base_url() . '/admin med din e-postadress och det lösenord du valde.');
        json_out(['ok' => true]);
    }
    if ($is('DELETE /admins/(\w+)')) {
        require_owner($me);
        if ($m[1] === $me['id']) json_out(['error' => 'Du kan inte ta bort dig själv.'], 400);
        if (DEMO) foreach ($d['admins'] as $a) if ($a['id'] === $m[1] && $a['email'] === DEMO_USER) json_out(['error' => 'Demokontot kan inte tas bort.'], 400);
        remove_where('admins', fn($a) => $a['id'] === $m[1]); ok();
    }
    if ($is('PUT /admins/me/password')) {
        if (DEMO) json_out(['error' => 'Inte tillgängligt i testversionen.'], 403);
        if (!password_verify((string) ($b['current'] ?? ''), $me['hash'])) json_out(['error' => 'Nuvarande lösenord stämmer inte.'], 400);
        if (strlen((string) ($b['password'] ?? '')) < 10) json_out(['error' => 'Nytt lösenord måste vara minst 10 tecken.'], 400);
        $d['admins'][admin_index($me['id'])]['hash'] = password_hash((string) $b['password'], PASSWORD_BCRYPT, ['cost' => 12]); ok();
    }

    json_out(['error' => 'Hittades inte'], 404);
}

function apply_section(array &$x, array $b): void
{
    $x['heading'] = str($b['heading'] ?? '', 200); $x['body'] = str($b['body'] ?? '', 20000);
    $x['heading_en'] = str($b['heading_en'] ?? '', 200); $x['body_en'] = str($b['body_en'] ?? '', 20000);
    if (isset($b['order']) && $b['order'] !== '') $x['order'] = (int) $b['order'];
    $x['imagePos'] = ($b['imagePos'] ?? '') === 'above' ? 'above' : 'below';
}
function apply_package(array &$x, array $b): void
{
    $x['name'] = str($b['name'] ?? '', 80); $x['name_en'] = str($b['name_en'] ?? '', 80);
    $x['tier'] = in_array($b['tier'] ?? '', TIERS, true) ? $b['tier'] : 'stor';
    $x['price'] = max(0, (int) ($b['price'] ?? 0));
    $x['description'] = str($b['description'] ?? '', 300); $x['description_en'] = str($b['description_en'] ?? '', 300);
    $x['active'] = truthy($b['active'] ?? false);
}
function apply_ad(array &$x, array $b): ?string
{
    foreach (['company', 'contactName', 'email', 'phone', 'website', 'facebook', 'instagram', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'invoiceEmail', 'note', 'packageName'] as $k)
        if (isset($b[$k])) $x[$k] = str($b[$k], $k === 'note' || $k === 'invoiceAddress' ? 1000 : 200);
    if (!empty($b['org'])) $x['org'] = $b['org'] === 'both' ? 'both' : org_of($b['org']);
    if (!empty($b['payment'])) $x['payment'] = $b['payment'] === 'faktura' ? 'faktura' : 'swish';
    if (isset($b['price'])) $x['price'] = max(0, (int) $b['price']);
    if (is_date($b['startDate'] ?? null)) $x['startDate'] = $b['startDate'];
    if (isset($b['paid'])) $x['paid'] = truthy($b['paid']);
    if (!empty($x['paid']) && empty($x['paidAt'])) $x['paidAt'] = now_iso(); // senast betalda visas först på sidan Sponsorer
    if (empty($x['paid'])) $x['paidAt'] = null;
    if (isset($b['recurring'])) $x['recurring'] = truthy($b['recurring']);
    if (in_array($b['tier'] ?? '', [...TIERS, 'none'], true)) $x['tier'] = $b['tier'];
    if (in_array($b['status'] ?? '', ['ny', 'aktiv', 'avslutad', 'avböjd'], true)) $x['status'] = $b['status'];
    return null;
}
function apply_post(array &$x, array $b): void
{
    $x['title'] = str($b['title'] ?? '', 200); $x['body'] = str($b['body'] ?? '', 50000);
    $x['title_en'] = str($b['title_en'] ?? '', 200); $x['body_en'] = str($b['body_en'] ?? '', 50000);
    $x['date'] = is_date($b['date'] ?? null) ? $b['date'] : ($x['date'] ?? today());
    $x['published'] = truthy($b['published'] ?? false);
    $x['org'] = ($b['org'] ?? '') === 'both' ? 'both' : org_of($b['org'] ?? '');
    if ($f = file_field('image')) { remove_image($x['image'] ?? null); $x['image'] = save_image($f); }
    if (($b['removeImage'] ?? '') === '1') { remove_image($x['image'] ?? null); $x['image'] = null; }
    // Fler bilder: visas bara inne i inlägget, under texten.
    $imgs = $x['images'] ?? [];
    $rm = is_array($b['removeImages'] ?? null) ? $b['removeImages'] : [];
    foreach ($imgs as $k => $src) if (in_array($src, $rm, true)) { remove_image($src); unset($imgs[$k]); }
    foreach (array_filter(upload_files($_FILES['images'] ?? null), 'is_image_file') as $f) if (count($imgs) < 40) $imgs[] = save_image($f);
    $x['images'] = array_values($imgs);
}
function apply_gallery(array &$x, array $b): void
{
    $x['title'] = str($b['title'] ?? '', 200); $x['caption'] = str($b['caption'] ?? '', 500);
    $x['title_en'] = str($b['title_en'] ?? '', 200); $x['caption_en'] = str($b['caption_en'] ?? '', 500);
    $x['date'] = is_date($b['date'] ?? null) ? $b['date'] : ($x['date'] ?? today());
    $x['org'] = ($b['org'] ?? '') === 'both' ? 'both' : org_of($b['org'] ?? '');
    foreach (['before', 'after'] as $k) {
        if ($f = file_field($k)) { remove_image($x[$k] ?? null); $x[$k] = save_image($f); }
        if (($b['remove_' . $k] ?? '') === '1') { remove_image($x[$k] ?? null); $x[$k] = null; }
    }
}
function clean_tpl(array $b): array
{
    return ['subject' => str($b['subject'] ?? '', 200), 'body' => str($b['body'] ?? '', 5000), 'subject_en' => str($b['subject_en'] ?? '', 200), 'body_en' => str($b['body_en'] ?? '', 5000)];
}
// Exempelannons när det inte finns någon riktig att förhandsgranska med.
function sample_ad(string $lang): array
{
    $p = null; foreach (DB::$d['packages'] as $x) if (($x['active'] ?? true) !== false) { $p = $x; break; }
    $p ??= ['id' => null, 'name' => 'Sponsor', 'price' => 0];
    return ['org' => 'hosianna', 'lang' => $lang, 'company' => 'Exempelföretaget AB', 'contactName' => 'Anna Andersson', 'email' => 'anna@exempel.se', 'orgNumber' => '556677-8899', 'phone' => '070-123 45 67', 'payment' => 'swish', 'packageId' => $p['id'], 'packageName' => $p['name'], 'price' => max(500, (int) $p['price']), 'orderNo' => 1234, 'recurring' => true, 'renewToken' => 'exempel', 'startDate' => today()];
}
// Exempelgåva för förhandsgranskningen av mejlen till givare.
function sample_gift(): array
{
    return ['id' => 'exempel', 'orderNo' => 1234, 'org' => 'hosianna', 'amount' => 500, 'method' => 'swish', 'name' => 'Anna Andersson', 'email' => 'anna@exempel.se', 'show' => false, 'monthly' => true, 'token' => 'exempel', 'createdAt' => now_iso(), 'lang' => 'sv'];
}
// Vilka filer som finns i innehall/ (visas under Inställningar).
function content_status(): array
{
    $pages = array_values(array_filter(PAGES, fn($p) => is_file(CONTENT_DIR . "/sidor/$p.sv.md")));
    $posts = count(glob(CONTENT_DIR . '/dagbok/*.sv.md') ?: []);
    return ['pages' => $pages, 'posts' => $posts];
}
