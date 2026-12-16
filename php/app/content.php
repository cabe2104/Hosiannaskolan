<?php
// Texter och dagboksinlägg som skrivs i GitHub, i mappen innehall/.
// De läses in automatiskt när webbplatsen startar första gången (tom databas),
// och huvudadministratören kan läsa in dem igen under Admin → Inställningar.
//
//   innehall/sidor/<sida>.sv.md    texterna på en sida, ett avsnitt per "# Rubrik"
//   innehall/sidor/<sida>.en.md    samma avsnitt på engelska (valfritt)
//   innehall/dagbok/<namn>.sv.md   ett dagboksinlägg (uppgifter överst mellan ---)
//   innehall/dagbok/<namn>.en.md   inlägget på engelska (valfritt)
//   innehall/bilder/               bilder som inläggen pekar på

declare(strict_types=1);

const CONTENT_DIR = ROOT . '/innehall';
const PAGES = ['home', 'info', 'gava', 'annonser', 'sponsorer', 'galleri', 'hosianna', 'nkc'];

function content_read(string $file): string
{
    if (!is_file($file)) return '';
    $s = (string) file_get_contents($file);
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);                // BOM från vissa redigerare
    $s = preg_replace('/<!--.*?-->/s', '', $s);                   // kommentarer
    return str_replace(["\r\n", "\r"], "\n", $s);
}

/** Delar en text i avsnitt: [['heading' => …, 'body' => …], …]. */
function content_sections(string $s): array
{
    $out = []; $cur = null;
    foreach (explode("\n", $s) as $line) {
        if (preg_match('/^#(?:\s+(.*))?$/', $line, $m)) { // en rad med bara # = nytt block utan rubrik
            if ($cur) $out[] = $cur;
            $cur = ['heading' => trim($m[1] ?? ''), 'body' => ''];
        } else {
            if (!$cur) { if (trim($line) === '') continue; $cur = ['heading' => '', 'body' => '']; }
            $cur['body'] .= $line . "\n";
        }
    }
    if ($cur) $out[] = $cur;
    foreach ($out as &$x) $x['body'] = trim(preg_replace("/\n{3,}/", "\n\n", $x['body']));
    return $out;
}

/** Uppgifter överst i ett inlägg (mellan två rader med ---) och resten av texten. */
function content_front(string $s): array
{
    $meta = [];
    if (preg_match('/^\s*---\n(.*?)\n---\n?(.*)$/s', $s, $m)) {
        foreach (explode("\n", $m[1]) as $line) {
            if (preg_match('/^\s*([\wåäöÅÄÖ]+)\s*:\s*(.*?)\s*$/u', $line, $kv)) $meta[mb_strtolower($kv[1])] = $kv[2];
        }
        $s = $m[2];
    }
    return [$meta, $s];
}

/**
 * Läser in filerna i innehall/ i databasen $d.
 * Sidor som har en fil ersätts helt. Inlägg läggs till, eller uppdateras om de lästs in förut.
 * Returnerar en sammanfattning.
 */
function content_import(array &$d): array
{
    $report = ['pages' => [], 'posts' => 0, 'errors' => []];
    foreach (PAGES as $page) {
        $sv = content_sections(content_read(CONTENT_DIR . "/sidor/$page.sv.md"));
        if (!$sv) continue;
        $en = content_sections(content_read(CONTENT_DIR . "/sidor/$page.en.md"));
        foreach ($d['sections'] as $x) if ($x['page'] === $page) remove_image($x['image'] ?? null);
        $d['sections'] = array_values(array_filter($d['sections'], fn($x) => $x['page'] !== $page));
        foreach ($sv as $i => $x) {
            $d['sections'][] = ['id' => id(), 'page' => $page, 'order' => $i + 1, 'heading' => $x['heading'], 'body' => $x['body'],
                'heading_en' => $en[$i]['heading'] ?? '', 'body_en' => $en[$i]['body'] ?? '', 'image' => null];
        }
        $report['pages'][] = $page;
    }

    foreach (glob(CONTENT_DIR . '/dagbok/*.sv.md') ?: [] as $file) {
        $key = basename($file, '.sv.md');
        [$meta, $text] = content_front(content_read($file));
        [, $textEn] = content_front(content_read(CONTENT_DIR . "/dagbok/$key.en.md"));
        $sv = content_sections($text)[0] ?? null;
        $en = content_sections($textEn)[0] ?? null;
        if (!$sv || $sv['heading'] === '') { $report['errors'][] = "$key.sv.md saknar rubrik (en rad som börjar med # )"; continue; }
        $idx = null;
        foreach ($d['posts'] as $i => $p) if (($p['source'] ?? '') === $key) $idx = $i;
        $post = $idx !== null ? $d['posts'][$idx] : ['id' => id(), 'image' => null, 'createdAt' => now_iso(), 'source' => $key];
        $post['title'] = $sv['heading']; $post['body'] = $sv['body'];
        $post['title_en'] = $en['heading'] ?? ''; $post['body_en'] = $en['body'] ?? '';
        $date = $meta['datum'] ?? $meta['date'] ?? '';
        $post['date'] = is_date($date) ? $date : ($post['date'] ?? today());
        $o = mb_strtolower(trim($meta['organisation'] ?? $meta['org'] ?? ''));
        $post['org'] = $o === 'nkc' ? 'nkc' : (in_array($o, ['båda', 'both'], true) ? 'both' : 'hosianna');
        $post['published'] = !in_array(mb_strtolower($meta['publicerad'] ?? $meta['published'] ?? 'ja'), ['nej', 'no', 'false', '0'], true);
        $img = basename($meta['bild'] ?? $meta['image'] ?? '');
        if ($img !== '' && ($post['imageSource'] ?? '') !== $img) {
            $path = CONTENT_DIR . '/bilder/' . $img;
            if (is_file($path)) {
                try { remove_image($post['image'] ?? null); $post['image'] = save_image_path($path); $post['imageSource'] = $img; }
                catch (Throwable $e) { $report['errors'][] = "$img: " . $e->getMessage(); }
            } else $report['errors'][] = "Bilden $img finns inte i innehall/bilder/";
        }
        if ($idx !== null) $d['posts'][$idx] = $post; else $d['posts'][] = $post;
        $report['posts']++;
    }
    return $report;
}
