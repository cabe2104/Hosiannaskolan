<?php
// Annonser har ingen giltighetstid. Det enda automatiska mejlet går till flergångsstödjare:
// första gången x månader (standard 6) efter startdatum, sedan var x:e månad efter förra mejlet,
// tills de har stöttat igen via länken i mejlet.

declare(strict_types=1);

const MAIL_KEYS = ['recurring', 'orderConfirmation', 'economy', 'paymentCheck'];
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
    DB::save();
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
