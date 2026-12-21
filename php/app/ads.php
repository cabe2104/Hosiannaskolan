<?php
// Annonser har ingen giltighetstid. Det enda automatiska mejlet går till flergångsstödjare:
// första gången x månader (standard 6) efter startdatum, sedan var x:e månad efter förra mejlet,
// tills de har stöttat igen via länken i mejlet.

declare(strict_types=1);

const MAIL_KEYS = ['recurring', 'orderConfirmation', 'economy', 'paymentCheck', 'giftConfirmation', 'monthlyGift'];
// Mejlen till givare (privatpersoner) byggs från gåvan, inte från en annons.
const GIFT_KEYS = ['giftConfirmation', 'monthlyGift'];
// Mejlen till ekonomi är alltid på svenska.
const ECONOMY_KEYS = ['economy', 'paymentCheck'];

// Samma företag känns igen på organisationsnumret (utan bindestreck; 12 siffror kortas till 10).
function org_key($nr): string
{
    $d = preg_replace('/\D/', '', (string) $nr);
    return strlen($d) === 12 ? substr($d, 2) : $d;
}
// Alla beställningar från samma företag (avböjda räknas inte). Utan organisationsnummer: bara annonsen själv.
function company_ads(array $ad): array
{
    $k = org_key($ad['orgNumber'] ?? '');
    if (strlen($k) < 6) return [$ad];
    return array_values(array_filter(DB::$d['ads'], fn($a) => org_key($a['orgNumber'] ?? '') === $k && ($a['status'] ?? '') !== 'avböjd'));
}
// Hjärtan på loggan för flergångsstödjare: ett för varje betald beställning efter den första.
// Tio betalda beställningar ger alltså nio hjärtan.
function heart_count(array $ad): int
{
    $all = company_ads($ad);
    if (!array_filter($all, fn($a) => !empty($a['recurring']))) return 0;
    return max(0, count(array_filter($all, fn($a) => !empty($a['paid']))) - 1);
}
function has_heart(array $ad): bool { return heart_count($ad) > 0; }

/**
 * Går igenom annonserna. Körs högst en gång i timmen när någon besöker sidan
 * (inget schemalagt jobb behövs), direkt när en annons ändras i admin, och
 * via /cron?key=… om webbhotellet har schemalagda jobb.
 */
function check_ads(bool $force = false): void
{
    $last = (int) (DB::$d['lastAdCheck'] ?? 0);
    if (!$force && time() - $last < 3600) return;
    DB::upgrade();
    $last = (int) (DB::$d['lastAdCheck'] ?? 0);
    if (!$force && time() - $last < 3600) return; // någon annan hann före
    DB::$d['lastAdCheck'] = time();
    DB::save();

    $today = today();
    foreach (array_keys(DB::$d['ads']) as $i) if (recurring_due(DB::$d['ads'][$i], $today)) send_ad_mail($i, 'recurring');
    foreach (array_keys(DB::$d['gifts']) as $i) if (monthly_due(DB::$d['gifts'][$i], $today)) send_gift_mail($i, 'monthlyGift');
    DB::save();
}

// ---------- Gåvor från privatpersoner ----------
// Uppgifter för betalning från utlandet. Samma uppgifter gäller båda organisationerna:
// finns de bara ifyllda för den ena används de även för den andra.
function abroad_info(string $org): string
{
    $o = orgs();
    $own = trim((string) ($o[$org]['international'] ?? ''));
    if ($own !== '') return $own;
    foreach (ORGS as $k) if (trim((string) ($o[$k]['international'] ?? '')) !== '') return trim($o[$k]['international']);
    return '';
}
// Nästa månadsmejl: en månad efter gåvan, sedan en månad efter förra mejlet.
function monthly_next(array $g): ?string
{
    if (empty($g['monthly']) || !empty($g['monthlyStoppedAt']) || empty($g['email'])) return null;
    return add_months(substr((string) (($g['monthlySentAt'] ?? '') ?: $g['createdAt']), 0, 10), 1);
}
function monthly_due(array $g, string $today): bool
{
    $next = monthly_next($g);
    if ($next === null || $next > $today) return false;
    $last = $g['monthlyLast'] ?? null;
    return !($last && empty($last['ok']) && time() - strtotime((string) $last['at']) < 86400);
}
function gift_method_name(string $m, bool $en): string
{
    return match ($m) { 'bankgiro' => 'Bankgiro', 'abroad' => $en ? 'Bank transfer from abroad' : 'Banköverföring från utlandet', 'manuell' => $en ? 'Manual' : 'Manuellt', default => 'Swish' };
}
// Betalningsuppgifterna som text (i mejlen). Utan belopp i månadsmejlet, där givaren väljer själv.
function gift_pay_text(array $g, bool $en, bool $withAmount = true): string
{
    $o = org($g['org']); $ref = pay_ref($g['orderNo'] ?? 0);
    $amt = $withAmount ? ($en ? 'Amount: ' : 'Belopp: ') . kr($g['amount'], $en ? 'en' : 'sv') . "
" : '';
    $msg = ($en ? 'Message: ' : 'Meddelande: ') . $ref;
    return match ($g['method']) {
        'bankgiro' => ($en ? "Pay by bank giro to {$o['bankgiro']} ({$o['name']}).
" : "Betala med bankgiro till {$o['bankgiro']} ({$o['name']}).
") . $amt . $msg,
        'abroad' => ($en ? "Make a bank transfer with these details:
" : "Gör en banköverföring med de här uppgifterna:
") . abroad_info($g['org']) . "
" . $amt . $msg,
        default => ($en ? "Pay by Swish to {$o['swish']} ({$o['name']}).
" : "Betala med Swish till {$o['swish']} ({$o['name']}).
") . $amt . $msg,
    };
}
function gift_vars(array $g): array
{
    $en = ($g['lang'] ?? 'sv') === 'en'; $lang = $en ? 'en' : 'sv'; $o = org($g['org'] ?? 'hosianna');
    $name = trim((string) ($g['name'] ?? ''));
    $q = ['org' => $g['org'], 'satt' => $g['method'] === 'manuell' ? 'swish' : $g['method']] + ($en ? ['lang' => 'en'] : []);
    return [
        'hälsning' => ($en ? 'Hello' : 'Hej') . ($name !== '' ? ' ' . $name : '') . ($en ? ',' : '!'),
        'namn' => $name, 'organisation' => $o['name'], 'belopp' => kr($g['amount'] ?? 0, $lang),
        'beställningsnr' => pay_ref($g['orderNo'] ?? 0), 'betalsätt' => gift_method_name((string) ($g['method'] ?? ''), $en),
        'betalningsinfo' => gift_pay_text($g, $en),
        'betalningsinfo_utan_belopp' => gift_pay_text($g, $en, false),
        'betalningslänk' => base_url() . '/ge/tack/' . $g['id'] . '?k=' . ($g['token'] ?? ''),
        'gåvolänk' => base_url() . '/ge?' . http_build_query($q) . '#ge',
        'avslutalänk' => base_url() . '/ge/avsluta/' . ($g['token'] ?? ''),
        'månadsgivare' => !empty($g['monthly']) ? t($lang, 'gift_monthly_mail', ['l' => base_url() . '/ge/avsluta/' . ($g['token'] ?? '')]) : '',
        'webbplats' => base_url(),
        'avsändare' => (DB::$d['settings']['smtp']['from'] ?? '') ?: ($o['email'] ?? ''),
    ];
}
function gift_mail(array $g, string $key, ?array $tpl = null): array
{
    $tpl ??= DB::$d['mailTemplates'][$key] ?? seed_mail_templates()[$key];
    $en = ($g['lang'] ?? 'sv') === 'en'; $vars = gift_vars($g);
    $subject = ($en && !empty($tpl['subject_en'])) ? $tpl['subject_en'] : $tpl['subject'];
    $body = ($en && !empty($tpl['body_en'])) ? $tpl['body_en'] : $tpl['body'];
    return ['subject' => trim(fill_tpl($subject, $vars)), 'text' => trim(preg_replace("/\n{3,}/", "\n\n", fill_tpl($body, $vars)))];
}
function send_gift_mail(int $i, string $key): array
{
    $g = DB::$d['gifts'][$i];
    $m = gift_mail($g, $key);
    $r = send_mail($g['email'], $m['subject'], $m['text']);
    $ok = $r['status'] === 'skickat' || DEMO;
    if ($key === 'monthlyGift') {
        DB::$d['gifts'][$i]['monthlyLast'] = ['at' => now_iso(), 'status' => $r['status'], 'ok' => $ok];
        if ($ok) DB::$d['gifts'][$i]['monthlySentAt'] = now_iso();
    }
    return $r;
}

// Nästa datum för mejlet till en flergångsstödjare: x månader efter startdatum, eller efter förra mejlet.
function recurring_next(array $ad): ?string
{
    if (empty($ad['recurring']) || empty($ad['startDate'])) return null;
    $months = (int) (DB::$d['settings']['recurringMonths'] ?? 6) ?: 6;
    $base = !empty($ad['recurringSentAt']) ? substr((string) $ad['recurringSentAt'], 0, 10) : $ad['startDate'];
    return add_months($base, $months);
}
function recurring_due(array $ad, string $today): bool
{
    $next = recurring_next($ad);
    if ($next === null || $next > $today || empty($ad['paid']) || $ad['status'] !== 'aktiv' || !empty($ad['renewedBy']) || empty($ad['email'])) return false;
    // Misslyckades förra försöket? Försök igen tidigast ett dygn senare, inte varje timme.
    $last = $ad['recurringLast'] ?? null;
    return !($last && empty($last['ok']) && time() - strtotime((string) $last['at']) < 86400);
}

// Mejlen byggs från mallarna under Admin → Utskick. {fält} byts mot annonsens uppgifter.
function reminder_vars(array $ad): array
{
    $en = ($ad['lang'] ?? 'sv') === 'en'; $lang = $en ? 'en' : 'sv'; $o = org($ad['org'] ?? 'hosianna');
    $pkg = null; foreach (DB::$d['packages'] as $p) if ($p['id'] === ($ad['packageId'] ?? null)) $pkg = $p;
    $alts = array_map(fn($p) => '– ' . ($en && !empty($p['name_en']) ? $p['name_en'] : $p['name']) . ': ' . price_label($p, $lang),
        array_filter(DB::$d['packages'], fn($p) => ($p['active'] ?? true) !== false));
    $token = $ad['renewToken'] ?? '';
    return [
        'kontaktperson' => ($ad['contactName'] ?? '') ?: ($ad['company'] ?? ''), 'företag' => $ad['company'] ?? '', 'organisation' => org_name($ad['org'] ?? 'hosianna', $lang),
        'startdatum' => fmt_date($lang, $ad['startDate'] ?? ''),
        'paket' => $pkg ? ($en && !empty($pkg['name_en']) ? $pkg['name_en'] : $pkg['name']) : ($ad['packageName'] ?? ''),
        'pris' => kr($ad['price'] ?? 0, $lang),
        'prisalternativ' => implode("\n", $alts),
        'stödlänk' => base_url() . '/stod/' . $token . ($en ? '?lang=en' : ''),
        'ordernummer' => pay_ref($ad['orderNo'] ?? 0), 'beställningsnr' => pay_ref($ad['orderNo'] ?? 0), 'webbplats' => base_url(),
        'namn' => $ad['company'] ?? '',
        'typ' => !empty($ad['gift']) ? 'Gåva' : 'Annons – ' . (($pkg['name'] ?? '') ?: ($ad['packageName'] ?? '')),
        'avsändare' => (DB::$d['settings']['smtp']['from'] ?? '') ?: ($o['email'] ?? ''),
        'organisationsnummer' => $ad['orgNumber'] ?? '', 'epost' => $ad['email'] ?? '', 'telefon' => ($ad['phone'] ?? '') ?: '–',
        'betalsätt' => match ($ad['payment'] ?? '') { 'faktura' => $en ? 'Invoice' : 'Faktura', 'bankgiro' => 'Bankgiro', 'abroad' => $en ? 'Bank transfer from abroad' : 'Banköverföring från utlandet', default => 'Swish' },
        'betalningsinfo' => payment_text($ad, $en),
        'flergångsstödjare' => !empty($ad['recurring']) ? t($lang, 'recurring_mail', ['m' => (int) (DB::$d['settings']['recurringMonths'] ?? 6)]) : '',
        'fakturauppgifter' => ($ad['payment'] ?? '') === 'faktura'
            ? implode("\n", array_map(fn($r) => mb_str_pad($r[0] . ':', 22) . (trim((string) $r[1]) !== '' ? trim((string) $r[1]) : '–'),
                [['Fakturamejl', $ad['invoiceEmail'] ?? ''], ['Fakturaadress', str_replace("\n", ', ', (string) ($ad['invoiceAddress'] ?? ''))], ['Kundens referens', $ad['invoiceRef'] ?? '']]))
            : '',
        'betalningsinstruktion' => ($ad['payment'] ?? '') === 'faktura'
            ? 'Skapa fakturan i bokföringssystemet.'
            : 'Betalningen kommer via Swish med meddelandet ' . pay_ref($ad['orderNo'] ?? 0) . '.',
    ];
}
// Betalningsuppgifterna i orderbekräftelsen.
function payment_text(array $ad, bool $en): string
{
    $o = org($ad['org'] ?? 'hosianna'); $ref = pay_ref($ad['orderNo'] ?? 0); $days = DB::$d['settings']['invoiceDueDays'] ?? 30; $price = (int) ($ad['price'] ?? 0);
    if (($ad['payment'] ?? '') === 'faktura') return $en
        ? "We will send an invoice to {$ad['company']}, reg. no. " . ($ad['orgNumber'] ?? '') . ', by email to ' . ($ad['invoiceEmail'] ?? '') . ".\nAmount: $price SEK. Payment terms $days days."
        : "Vi skickar en faktura till {$ad['company']}, org.nr " . ($ad['orgNumber'] ?? '') . ', via e-post till ' . ($ad['invoiceEmail'] ?? '') . ".\nBelopp: $price kr. Betalningsvillkor $days dagar.";
    return $en ? "Pay by Swish to {$o['swish']} ({$o['name']}).\nAmount: $price SEK\nMessage: $ref" : "Betala med Swish till {$o['swish']} ({$o['name']}).\nBelopp: $price kr\nMeddelande: $ref";
}
function fill_tpl($tpl, array $vars): string
{
    return preg_replace_callback('/\{([\wåäöÅÄÖ_]+)\}/u', fn($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], (string) $tpl);
}
function reminder_mail(array $ad, ?array $tpl = null, string $key = 'recurring'): array
{
    $tpl ??= DB::$d['mailTemplates'][$key] ?? seed_mail_templates()[$key];
    if (in_array($key, ECONOMY_KEYS, true)) $ad['lang'] = 'sv';
    $en = ($ad['lang'] ?? 'sv') === 'en'; $vars = reminder_vars($ad);
    $subject = ($en && !empty($tpl['subject_en'])) ? $tpl['subject_en'] : $tpl['subject'];
    $body = ($en && !empty($tpl['body_en'])) ? $tpl['body_en'] : $tpl['body'];
    // Tomma fält (t.ex. {flergångsstödjare}) lämnar inte flera tomma rader efter sig.
    return ['subject' => trim(fill_tpl($subject, $vars)), 'text' => trim(preg_replace("/\n{3,}/", "\n\n", fill_tpl($body, $vars)))];
}
// Skickar stödmejlet och sparar resultatet (recurringLast) så att admin ser om det gick iväg.
// Bara ett mejl som faktiskt skickats räknas: då flyttas nästa utskick fram x månader.
function send_ad_mail(int $i, string $key, bool $manual = false): array
{
    if (empty(DB::$d['ads'][$i]['renewToken'])) DB::$d['ads'][$i]['renewToken'] = bin2hex(random_bytes(16));
    $ad = DB::$d['ads'][$i];
    $m = reminder_mail($ad, null, $key);
    $r = send_mail($ad['email'], $m['subject'], $m['text']);
    $sent = $r['status'] === 'skickat' || DEMO;
    DB::$d['ads'][$i]['recurringLast'] = ['at' => now_iso(), 'status' => $r['status'], 'ok' => $sent, 'manual' => $manual, 'to' => $ad['email']];
    if ($sent) DB::$d['ads'][$i]['recurringSentAt'] = now_iso();
    return $r;
}
function send_reminder(int $i): array { return send_ad_mail($i, 'recurring', true); }
