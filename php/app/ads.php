<?php
// Annonser: avpublicering när perioden är slut och påminnelsemejl innan dess.

declare(strict_types=1);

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
    $days = (int) (DB::$d['settings']['reminderDaysBefore'] ?? 7) ?: 7;
    $limit = date('Y-m-d', strtotime("+$days days"));
    foreach (array_keys(DB::$d['ads']) as $i) {
        $ad = &DB::$d['ads'][$i];
        if ($ad['status'] === 'aktiv' && ($ad['endDate'] ?? '') <= $today) $ad['status'] = 'utgången';
        $send = $ad['status'] === 'aktiv' && empty($ad['reminderSentAt']) && empty($ad['renewedBy']) && !empty($ad['email']) && ($ad['endDate'] ?? '') <= $limit;
        unset($ad);
        if ($send) send_reminder($i);
    }
    DB::save();
}

// Påminnelsemejlet byggs från mallen under Admin → Utskick. {fält} byts mot annonsens uppgifter.
function reminder_vars(array $ad): array
{
    $en = ($ad['lang'] ?? 'sv') === 'en'; $lang = $en ? 'en' : 'sv'; $o = org($ad['org'] ?? 'hosianna');
    $pkg = null; foreach (DB::$d['packages'] as $p) if ($p['id'] === ($ad['packageId'] ?? null)) $pkg = $p;
    $renewPrice = $pkg && ($pkg['active'] ?? true) !== false ? $pkg['price'] : ($ad['price'] ?? 0);
    $daysLeft = !empty($ad['endDate']) ? max(0, (int) round((strtotime($ad['endDate']) - strtotime(today())) / 86400)) : '';
    $alts = array_map(fn($p) => '– ' . ($en && !empty($p['name_en']) ? $p['name_en'] : $p['name']) . ': ' . kr($p['price'], $lang),
        array_filter(DB::$d['packages'], fn($p) => ($p['active'] ?? true) !== false));
    return [
        'kontaktperson' => ($ad['contactName'] ?? '') ?: ($ad['company'] ?? ''), 'företag' => $ad['company'] ?? '', 'organisation' => $o['name'],
        'slutdatum' => fmt_date($lang, $ad['endDate'] ?? ''), 'startdatum' => fmt_date($lang, $ad['startDate'] ?? ''), 'dagar_kvar' => $daysLeft,
        'paket' => $pkg ? ($en && !empty($pkg['name_en']) ? $pkg['name_en'] : $pkg['name']) : ($ad['packageName'] ?? ''),
        'pris' => kr($ad['price'] ?? 0, $lang), 'förnyelsepris' => kr($renewPrice ?: 0, $lang),
        'prisalternativ' => implode("\n", $alts),
        'förnyelselänk' => base_url() . '/annonser?forlang=' . ($ad['renewToken'] ?? '') . ($en ? '&lang=en' : ''),
        'ordernummer' => $ad['orderNo'] ?? '', 'webbplats' => base_url(),
    ];
}
function fill_tpl($tpl, array $vars): string
{
    return preg_replace_callback('/\{([\wåäöÅÄÖ_]+)\}/u', fn($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], (string) $tpl);
}
function reminder_mail(array $ad, ?array $tpl = null): array
{
    $tpl ??= DB::$d['mailTemplates']['reminder'];
    $en = ($ad['lang'] ?? 'sv') === 'en'; $vars = reminder_vars($ad);
    $subject = ($en && !empty($tpl['subject_en'])) ? $tpl['subject_en'] : $tpl['subject'];
    $body = ($en && !empty($tpl['body_en'])) ? $tpl['body_en'] : $tpl['body'];
    return ['subject' => fill_tpl($subject, $vars), 'text' => fill_tpl($body, $vars)];
}
function send_reminder(int $i): array
{
    DB::$d['ads'][$i]['reminderSentAt'] = now_iso();
    $ad = DB::$d['ads'][$i];
    $m = reminder_mail($ad);
    return send_mail($ad['email'], $m['subject'], $m['text']);
}
