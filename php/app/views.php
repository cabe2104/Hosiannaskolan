<?php
// Sidorna på svenska eller engelska. Allt innehåll escapas; admintexter får enkel formatering.

declare(strict_types=1);

// Versionsnummer på CSS och JS, så att webbläsare alltid hämtar den senaste designen.
function asset_v(): string
{
    static $v = null;
    return $v ??= substr(sha1((string) @file_get_contents(ROOT . '/css/style.css') . (string) @file_get_contents(ROOT . '/js/site.js')), 0, 10);
}

// Fritext -> HTML: stycken, radbrytningar, **fet**, länkar.
function rich_text($s): string
{
    $parts = array_filter(preg_split('/\n{2,}/', trim((string) $s)), fn($p) => $p !== '');
    return implode('', array_map(function ($p) {
        $h = esc($p);
        $h = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $h);
        $h = preg_replace('#(https?://[^\s<]+)#', '<a href="$1" rel="noopener" target="_blank">$1</a>', $h);
        return '<p>' . str_replace("\n", '<br>', $h) . '</p>';
    }, $parts));
}
function plain($s, int $n = 160): string
{
    $x = trim(preg_replace('/\s+/u', ' ', str_replace('**', '', (string) $s)));
    return mb_strlen($x) > $n ? mb_substr($x, 0, $n - 1) . '…' : $x;
}
function ext_url(?string $u): string { $u = (string) $u; return ($u !== '' && !preg_match('#^https?://#', $u)) ? 'https://' . $u : $u; }
function orgs(): array { return DB::$d['settings']['orgs']; }
// Galleriet (fliken och bilderna på Hosiannaskolan och NKC) visas bara när det är påslaget under Inställningar.
function show_gallery(): bool { return !empty(DB::$d['settings']['showGallery']); }
const ORG_PATH = ['hosianna' => '/hosiannaskolan', 'nkc' => '/nkc'];
const ORG_LOGO = ['hosianna' => '/img/hosianna-mark.png', 'nkc' => '/img/nkc-logo.png'];
const NAV = [
    ['/', 'nav_diary', 'home'], ['/annonser', 'nav_ads', 'annonser'], ['/ge', 'nav_give', 'gava'], ['/sponsorer', 'nav_sponsors', 'sponsorer'],
    ['/galleri', 'nav_gallery', 'galleri'], ['/hosiannaskolan', 'nav_hosianna', 'hosianna'], ['/nkc', 'nav_nkc', 'nkc'],
];

function lang_url(string $path, string $lang): string
{
    $p = parse_url($path ?: '/');
    parse_str($p['query'] ?? '', $q);
    $q['lang'] = $lang;
    return ($p['path'] ?? '/') . '?' . http_build_query($q);
}

function layout(array $ctx, array $o): string
{
    $lang = $ctx['lang'];
    $s = DB::$d['settings'];
    $title = $o['title'] ?? ''; $active = $o['active'] ?? ''; $meta = $o['meta'] ?? [];
    $site = L($lang, $s, 'siteName');
    $fullTitle = $title ? "$title – $site" : $site . ' – ' . L($lang, $s, 'tagline');
    $base = base_url();
    $img = $meta['image'] ?? '';
    $ogImg = $img ? (str_starts_with($img, 'http') ? $img : $base . $img) : $base . '/img/og-default.png';
    $other = $lang === 'en' ? 'sv' : 'en';
    $desc = $meta['description'] ?? L($lang, $s, 'tagline');
    $nav = implode('', array_map(fn($n) => '<a href="' . $n[0] . '"' . ($n[2] === $active ? ' aria-current="page"' : '') . ' class="tab-' . $n[2] . '">' . t($lang, $n[1]) . '</a>', array_filter(NAV, fn($n) => $n[2] !== 'galleri' || show_gallery())));
    $footer = '';
    foreach (ORGS as $k) {
        $og = orgs()[$k];
        $footer .= '<div class="footer-org">
        <a href="' . ORG_PATH[$k] . '" class="footer-logo footer-logo-' . $k . '"><img src="' . ($k === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png') . '" alt="' . esc($og['name']) . '"></a>
        <p>' . esc($og['address']) . ($og['email'] ? '<br><a href="mailto:' . esc($og['email']) . '">' . esc($og['email']) . '</a>' : '') . '</p>
        ' . social_links($og, $lang) . '
      </div>';
    }
    $i18n = json_encode(['link_copied' => t($lang, 'link_copied'), 'ig_copied_share' => t($lang, 'ig_copied_share'), 'ig_downloaded' => t($lang, 'ig_downloaded'), 'ig_noimage' => t($lang, 'ig_noimage'), 'pause' => t($lang, 'pause'), 'play' => t($lang, 'play')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $v = asset_v();
    $langHref = esc(lang_url($ctx['path'], $other));
    return '<!DOCTYPE html>
<html lang="' . $lang . '">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . esc($fullTitle) . '</title>
<meta name="description" content="' . esc($desc) . '">
<meta property="og:type" content="' . esc($meta['type'] ?? 'website') . '">
<meta property="og:title" content="' . esc($meta['ogTitle'] ?? $fullTitle) . '">
<meta property="og:description" content="' . esc($desc) . '">
<meta property="og:image" content="' . esc($ogImg) . '">
<meta property="og:locale" content="' . ($lang === 'en' ? 'en_GB' : 'sv_SE') . '">
' . (!empty($meta['url']) ? '<meta property="og:url" content="' . esc($base . $meta['url']) . '">' : '') . '
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/img/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/style.css?v=' . $v . '">
</head>
<body class="page-' . esc($active) . '">
' . (DEMO ? '<div class="demo-banner">' . esc(t($lang, 'demo_banner')) . ' <code>' . DEMO_USER . '</code>, ' . t($lang, 'password') . ' <code>' . DEMO_PASS . '</code>.</div>' : '') . '
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/"><img src="/img/hosianna-mark.png" alt="Hosiannaskolan"><span class="brand-nkc"><img src="/img/nkc-logo.png" alt="NKC"></span><span class="brand-name">' . esc($site) . '</span></a>
    <div class="header-right">
      <a class="lang" href="' . $langHref . '" hreflang="' . $other . '" lang="' . $other . '" title="' . esc(t($lang, 'lang_switch')) . '">' . t($lang, 'lang_code') . '</a>
      <button class="nav-toggle" aria-expanded="false" aria-controls="nav">' . t($lang, 'menu') . '</button>
    </div>
  </div>
  <nav id="nav" class="tabs-nav"><div class="wrap">' . $nav . '</div></nav>
</header>
<main>' . $o['body'] . '</main>
<footer class="site-footer">
  <div class="wrap footer-inner">' . $footer . '</div>
  <div class="wrap footer-support"><h3>' . t($lang, 'support_title') . '</h3>' . support_buttons($lang) . '</div>
  <div class="wrap footer-bottom"><span>© ' . date('Y') . ' ' . esc($site) . '</span><span><a href="' . $langHref . '">' . t($lang, 'lang_switch') . '</a> · <a href="/admin">Admin</a></span></div>
</footer>
<script>window.I18N=' . $i18n . '</script>
<script src="/js/site.js?v=' . $v . '" defer></script>
</body></html>';
}

// Ikoner för webbplats, Facebook och Instagram (enfärgade, ärver textfärgen).
const ICONS = [
    'website' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9s-1.3 6.4-3.9 9c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.6 12 3z"/></svg>',
    'facebook' => '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21h3.1z"/></svg>',
    'instagram' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r="1" fill="currentColor" stroke="none"/></svg>',
];
function social_links(array $o, string $lang, string $rel = 'noopener'): string
{
    $name = $o['name'] ?? $o['company'] ?? '';
    $links = array_filter([['website', $o['website'] ?? '', t($lang, 'website')], ['facebook', $o['facebook'] ?? '', 'Facebook'], ['instagram', $o['instagram'] ?? '', 'Instagram']], fn($l) => $l[1] !== '');
    if (!$links) return '';
    return '<p class="social">' . implode('', array_map(fn($l) => '<a class="social-icon social-' . $l[0] . '" href="' . esc(ext_url($l[1])) . '" target="_blank" rel="' . $rel . '" aria-label="' . esc($l[2] . ' – ' . $name) . '" title="' . esc($l[2]) . '">' . ICONS[$l[0]] . '</a>', $links)) . '</p>';
}

function page_sections(string $page): array
{
    $list = array_values(array_filter(DB::$d['sections'], fn($x) => $x['page'] === $page));
    usort($list, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
    return $list;
}
function sections_html(string $lang, string $page, bool $skipFirst = false): string
{
    $list = page_sections($page);
    return section_blocks($lang, $skipFirst ? array_slice($list, 1) : $list);
}
// Textblocken på en sida: blockets bild (Admin → Texter) visas stor under texten,
// eller ovanför om det är valt för blocket, så att sidan växlar mellan bild och text.
function section_blocks(string $lang, array $list): string
{
    return implode('', array_map(function ($x) use ($lang) {
        $img = !empty($x['image']) ? '<img src="' . esc($x['image']) . '" alt="" class="section-img" loading="lazy">' : '';
        $above = ($x['imagePos'] ?? 'below') === 'above';
        return '
    <section class="text-section' . ($img ? ' has-image img-' . ($above ? 'above' : 'below') : '') . '">
      ' . ($above ? $img : '') . (L($lang, $x, 'heading') !== '' ? '<h2>' . esc(L($lang, $x, 'heading')) . '</h2>' : '') . '<div class="prose">' . rich_text(L($lang, $x, 'body')) . '</div>' . ($above ? '' : $img) . '
    </section>';
    }, $list));
}
// Bilden som hör till sidans första text (rubrik och ingress) visas under ingressen.
function head_img(?array $f): string
{
    return !empty($f['image']) ? '<img src="' . esc($f['image']) . '" alt="" class="head-img">' : '';
}
function page_head(string $lang, string $page, string $fallback): string
{
    $f = page_sections($page)[0] ?? null;
    return '<div class="page-head"><div class="wrap narrow"><h1>' . esc(L($lang, $f, 'heading') ?: $fallback) . '</h1>' . ($f ? '<div class="lead prose">' . rich_text(L($lang, $f, 'body')) . '</div>' : '') . head_img($f) . '</div></div>';
}

// Paketnivå: 'bas' = bara företagsnamnet på sidan Sponsorer, 'mellan' = loggan på sidan Sponsorer,
// 'stor' = loggan rullar även på startsidan med länkar. Annonser från före paketen räknas som stora.
const TIERS = ['bas', 'mellan', 'stor'];
// 'none' = manuell annons utan paket: loggan (eller namnet) på sidan Sponsorer, utan paketnamn och inte i bildspelet.
function ad_tier(array $a): string { if (($a['tier'] ?? '') === 'none') return 'none'; return in_array($a['tier'] ?? 'stor', TIERS, true) ? ($a['tier'] ?? 'stor') : 'stor'; }
function tier_rank(array $a): int { $r = array_search(ad_tier($a), TIERS, true); return $r === false ? -1 : $r; }
function active_ads(?string $tier = null): array
{
    $d = today();
    $ads = array_values(array_filter(DB::$d['ads'], fn($a) => $a['status'] === 'aktiv' && ($a['startDate'] ?? '') <= $d));
    // Ett företag (samma organisationsnummer) visas bara en gång: med sitt största paket,
    // en logga från någon av beställningarna och hjärta om det har gjort sig förtjänt av det.
    $groups = [];
    foreach ($ads as $a) { $k = org_key($a['orgNumber'] ?? ''); $groups[strlen($k) >= 6 ? $k : 'id:' . $a['id']][] = $a; }
    $rank = fn($a) => [tier_rank($a), (int) $a['price'], (string) ($a['startDate'] ?? '')];
    $ads = [];
    foreach ($groups as $g) {
        usort($g, fn($x, $y) => $rank($y) <=> $rank($x));
        $best = $g[0];
        if (empty($best['logo'])) foreach ($g as $x) if (!empty($x['logo'])) { $best['logo'] = $x['logo']; break; }
        // Länkar som bara står i en annan av företagets beställningar följer också med.
        foreach (['website', 'facebook', 'instagram'] as $k) if (trim((string) ($best[$k] ?? '')) === '') foreach ($g as $x) if (trim((string) ($x[$k] ?? '')) !== '') { $best[$k] = $x[$k]; break; }
        $best['hearts'] = heart_count($best);
        $ads[] = $best;
    }
    if ($tier) $ads = array_values(array_filter($ads, fn($a) => ad_tier($a) === $tier));
    usort($ads, fn($a, $b) => ((int) $b['price'] <=> (int) $a['price']) ?: strcasecmp((string) $a['company'], (string) $b['company']));
    return $ads;
}
function active_packages(): array
{
    $p = array_values(array_filter(DB::$d['packages'], fn($p) => !empty($p['active'])));
    usort($p, fn($a, $b) => (array_search(ad_tier($a), TIERS, true) <=> array_search(ad_tier($b), TIERS, true)) ?: ((int) $a['price'] <=> (int) $b['price']));
    return $p;
}
function price_label(array $p, string $lang): string { return (int) $p['price'] > 0 ? t($lang, 'from_price', ['p' => kr($p['price'], $lang)]) : t($lang, 'any_amount'); }
// Hjärtan på loggan för flergångsstödjare: ett per betald beställning efter den första.
function heart(array $a, string $lang, ?int $n = null): string
{
    $n ??= $a['hearts'] ?? heart_count($a);
    if ($n < 1) return '';
    $label = esc(t($lang, 'recurring_badge')) . ($n > 1 ? ' · ' . $n : '');
    return '<span class="hearts" title="' . $label . '">' . str_repeat('<span class="heart" aria-hidden="true">♥</span>', $n) . '<span class="sr-only">' . $label . '</span></span>';
}
function ad_logo(array $a, string $lang, string $cls): string
{
    $logo = ad_tier($a) !== 'bas' && !empty($a['logo']);
    return '<div class="' . $cls . ((($a['hearts'] ?? heart_count($a)) > 0) ? ' is-recurring' : '') . '">' . ($logo ? '<img src="' . esc($a['logo']) . '" alt="' . esc($a['company']) . '"' . (($dim = image_dims($a['logo'])) ? ' style="--lw:' . $dim[0] . 'px;--lh:' . $dim[1] . 'px"' : '') . '>' : '<span class="slide-name">' . esc($a['company']) . '</span>') . heart($a, $lang) . '</div>';
}

function carousel_controls(string $lang, int $n): string
{
    if ($n < 2) return '';
    $dots = '';
    for ($i = 0; $i < $n; $i++) $dots .= '<button type="button" aria-label="' . ($i + 1) . '"' . ($i === 0 ? ' aria-current="true"' : '') . '></button>';
    return '<div class="slide-controls">
    <button type="button" class="slide-prev" aria-label="' . esc(t($lang, 'prev')) . '">‹</button>
    <div class="slide-dots">' . $dots . '</div>
    <button type="button" class="slide-next" aria-label="' . esc(t($lang, 'next')) . '">›</button>
    <button type="button" class="slide-pause" aria-label="' . esc(t($lang, 'pause')) . '">❚❚</button>
  </div>';
}

function ad_slideshow(string $lang): string
{
    // Lägsta frånpris bland paketen (baspaketet), inte stora paketets.
    $prices = array_filter(array_map(fn($p) => (int) $p['price'], active_packages()));
    $minPrice = $prices ? min($prices) : 0;
    $slides = array_map(function ($a) use ($lang) {
        $o = org($a['org'] ?? 'hosianna');
        return '<li class="slide">
      ' . ad_logo($a, $lang, 'slide-logo') . '
      <div class="slide-info">
        <strong>' . esc($a['company']) . '</strong>
        ' . (!empty($a['adText']) ? '<span>' . esc($a['adText']) . '</span>' : '') . '
        <span class="slide-org">' . t($lang, 'supports') . ' ' . esc(org_name($a['org'] ?? 'hosianna', $lang)) . '</span>
        ' . social_links($a, $lang, 'noopener sponsored') . '
      </div>
    </li>';
    }, active_ads('stor'));
    $slides[] = '<li class="slide slide-cta">
      <div class="slide-info"><strong>' . t($lang, 'your_ad_here') . '</strong><span>' . t($lang, 'your_ad_here_text') . '</span>
      <a class="btn btn-sm" href="/annonser">' . t($lang, 'advertise_cta') . ($minPrice ? ' – ' . t($lang, 'from') . ' ' . kr($minPrice, $lang) : '') . '</a></div>
    </li>';
    return '<section class="slideshow" data-carousel aria-roledescription="carousel" aria-label="' . esc(t($lang, 'sponsors')) . '" data-interval="' . ((int) DB::$d['settings']['slideSeconds'] ?: 5) . '">
    <div class="slideshow-head"><h2>' . t($lang, 'sponsors') . '</h2><span><a href="/sponsorer">' . t($lang, 'sponsors_page_title') . '</a> · <a href="/annonser">' . t($lang, 'become_sponsor') . '</a></span></div>
    <div class="slideshow-frame carousel-frame">
      <ul class="slides">' . implode('', $slides) . '</ul>
      ' . carousel_controls($lang, count($slides)) . '
    </div>
  </section>';
}

// Bildspel med bilder från branden överst på startsidan. Bara rubriken ligger ovanpå bilderna;
// bildtexten för aktuell bild visas i en list direkt under.
function hero_show(string $lang, ?array $f): string
{
    $slides = DB::$d['heroSlides'] ?? [];
    usort($slides, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
    $text = '<div class="hero-text wrap"><h1>' . esc(L($lang, $f, 'heading') ?: t($lang, 'nav_diary')) . '</h1></div>';
    if (!$slides) return '<section class="hero-show hero-empty">' . $text . '</section>';
    $imgs = ''; $caps = '';
    foreach ($slides as $i => $s) {
        $imgs .= '<li class="slide hero-slide"><span class="hero-bg" style="background-image:url(\'' . esc($s['image']) . '\')"></span><img src="' . esc($s['image']) . '" alt="' . esc(L($lang, $s, 'caption')) . '" ' . ($i ? 'loading="lazy"' : 'fetchpriority="high"') . '></li>';
        $caps .= '<li class="carousel-caption' . ($i ? '' : ' on') . '">' . esc(L($lang, $s, 'caption')) . '</li>';
    }
    return '<section class="hero-show" data-carousel aria-roledescription="carousel" aria-label="' . esc(t($lang, 'fire_images')) . '" data-interval="6">
    <div class="carousel-frame">
      <ul class="slides">' . $imgs . '</ul>
      ' . $text . '
    </div>
    <div class="hero-bar"><div class="wrap hero-bar-inner">
      <ul class="hero-captions" aria-live="polite">' . $caps . '</ul>
      ' . carousel_controls($lang, count($slides)) . '
    </div></div>
  </section>';
}

function hero_intro(string $lang, ?array $f): string
{
    $text = trim(L($lang, $f, 'body'));
    return '<section class="wrap narrow hero-intro">
    ' . ($text !== '' ? '<div class="prose lead">' . rich_text($text) . '</div>' : '') . head_img($f) . '
    <div class="hero-cta">
      <a class="btn" href="/ge">' . t($lang, 'give_now') . '</a>
      <a class="btn btn-ghost" href="/annonser">' . t($lang, 'advertise_cta') . '</a>
    </div>
  </section>';
}

function media_block(string $lang, string $slot): string
{
    $m = DB::$d['homeMedia'][$slot] ?? null;
    if (!$m || empty($m['src'])) return '';
    $cap = L($lang, $m, 'caption');
    if ($m['type'] === 'youtube') return '';
    if ($m['type'] === 'video') $inner = '<video src="' . esc($m['src']) . '" playsinline preload="metadata" ' . (!empty($m['autoplay']) ? 'autoplay muted loop' : 'controls') . '></video>';
    else $inner = '<img src="' . esc($m['src']) . '" alt="' . esc($cap) . '" loading="lazy">';
    return '<figure class="wrap media-block media-' . $slot . '">' . $inner . ($cap !== '' ? '<figcaption>' . esc($cap) . '</figcaption>' : '') . '</figure>';
}

// Sidan Sponsorer: företagen med den senast betalda först. Baspaketet visar bara namnet,
// mellanpaketet loggan och stora paketet loggan med länkar.
function paid_order(array $list): array
{
    usort($list, fn($a, $b) => strcmp((string) (($b['paidAt'] ?? '') ?: ($b['createdAt'] ?? '')), (string) (($a['paidAt'] ?? '') ?: ($a['createdAt'] ?? ''))));
    return $list;
}
function sponsor_list(string $lang, array $ads): string
{
    $label = !empty(DB::$d['settings']['showTierLabel']);
    return '<ul class="sponsor-grid">' . implode('', array_map(function ($a) use ($lang, $label) {
        $tier = ad_tier($a); $hasLogo = $tier !== 'bas' && !empty($a['logo']);
        $cls = $tier === 'none' ? ($hasLogo ? 'sponsor-mellan sponsor-none' : 'sponsor-bas sponsor-none') : 'sponsor-' . $tier;
        return '<li class="sponsor ' . $cls . '">' . ad_logo($a, $lang, 'sponsor-logo')
            . ($hasLogo ? '<strong class="sponsor-company">' . esc($a['company']) . '</strong>' : '')
            . ($tier === 'stor' && !empty($a['adText']) ? '<span class="sponsor-text">' . esc($a['adText']) . '</span>' : '')
            . '<span class="sponsor-org">' . t($lang, 'supports') . ' ' . esc(org_name($a['org'] ?? 'hosianna', $lang)) . '</span>'
            . ($tier === 'none'
                ? (trim((string) ($a['packageName'] ?? '')) !== '' ? '<span class="sponsor-tier tier-none">' . esc(trim((string) $a['packageName'])) . '</span>' : '')
                : ($label ? '<span class="sponsor-tier tier-' . $tier . '">' . t($lang, 'tier_' . $tier) . '</span>' : ''))
            . ($tier === 'stor' || $tier === 'none' ? social_links($a, $lang, 'noopener sponsored') : '') . '</li>';
    }, $ads)) . '</ul>';
}
// Privatpersoner som valt att visa sitt namn, när gåvan har kommit in.
function visible_givers(): array
{
    return paid_order(array_values(array_filter(DB::$d['gifts'] ?? [], fn($g) => ($g['status'] ?? '') === 'visas' && trim((string) ($g['name'] ?? '')) !== '')));
}

function org_tag(?string $org): string
{
    if ($org === 'both') return org_tag('hosianna') . ' ' . org_tag('nkc'); // gemensamma bilder och inlägg
    return '<span class="tag tag-' . esc($org) . '">' . ($org === 'nkc' ? 'NKC' : 'Hosiannaskolan') . '</span>';
}
// Hör bilden till organisationen? Bilder märkta "both" hör till båda.
function for_org(array $item, string $org): bool { return $item['org'] === $org || $item['org'] === 'both'; }

function post_cards(string $lang, array $posts): string
{
    if (!$posts) return '<p class="muted">' . t($lang, 'no_posts') . '</p>';
    return '<div class="post-grid">' . implode('', array_map(fn($p) => '
    <article class="post-card">
      <a href="/dagbok/' . esc($p['id']) . '">
        ' . (($cover = ($p['image'] ?? '') ?: ($p['images'][0] ?? '')) ? '<img src="' . esc($cover) . '" alt="" loading="lazy">' : '<div class="post-card-ph ph-' . esc($p['org']) . '">' . ($p['org'] === 'both' ? '<img src="' . ORG_LOGO['hosianna'] . '" alt=""><img src="' . ORG_LOGO['nkc'] . '" alt="" class="ph-nkc-logo">' : '<img src="' . (ORG_LOGO[$p['org']] ?? ORG_LOGO['hosianna']) . '" alt="">') . '</div>') . '
        <div class="post-card-body">
          <div class="post-meta"><time datetime="' . esc($p['date']) . '">' . fmt_date($lang, $p['date']) . '</time>' . org_tag($p['org']) . '</div>
          <h3>' . esc(L($lang, $p, 'title')) . '</h3>
          <p>' . esc(plain(L($lang, $p, 'body'), 140)) . '</p>
        </div>
      </a>
    </article>', $posts)) . '</div>';
}

// $org: visas bilderna för en organisation får gemensamma bilder bara den organisationens namn.
function gallery_items(string $lang, array $items, string $org = ''): string
{
    if (!$items) return '<p class="muted">' . t($lang, 'no_images') . '</p>';
    return '<div class="gallery">' . implode('', array_map(function ($g) use ($lang, $org) {
        $title = L($lang, $g, 'title'); $cap = L($lang, $g, 'caption');
        $media = (!empty($g['before']) && !empty($g['after']))
            ? '<div class="compare" style="--pos:50%"><img src="' . esc($g['after']) . '" alt="' . t($lang, 'after') . '" class="compare-after"><div class="compare-before-wrap"><img src="' . esc($g['before']) . '" alt="' . t($lang, 'before') . '"></div><span class="lbl lbl-before">' . t($lang, 'before') . '</span><span class="lbl lbl-after">' . t($lang, 'after') . '</span><input type="range" min="0" max="100" value="50" aria-label="' . esc(t($lang, 'compare')) . '"></div>'
            : '<div class="single"><img src="' . esc($g['before'] ?: $g['after']) . '" alt="' . esc($title) . '" loading="lazy"><span class="lbl lbl-before">' . t($lang, !empty($g['before']) ? 'before' : 'after') . '</span></div>';
        return '<figure class="gallery-item">' . $media . '<figcaption><span class="post-meta">' . org_tag($g['org'] === 'both' && $org !== '' ? $org : $g['org']) . '</span><strong>' . esc($title) . '</strong>' . ($cap !== '' ? '<span>' . esc($cap) . '</span>' : '') . '</figcaption></figure>';
    }, $items)) . '</div>';
}

function org_filter(string $lang, string $base, string $current): string
{
    $opts = [['', t($lang, 'all')], ['hosianna', 'Hosiannaskolan'], ['nkc', 'Nordanstigs Kristna Center']];
    return '<nav class="chips" aria-label="Filter">' . implode('', array_map(fn($o) => '<a href="' . $base . ($o[0] !== '' ? '?org=' . $o[0] : '') . '"' . ($current === $o[0] ? ' aria-current="true"' : '') . '>' . esc($o[1]) . '</a>', $opts)) . '</nav>';
}

// Nyaste datum först. Inlägg med samma datum i den ordning som valts med pilarna under Admin → Dagbok
// (lägre 'order' först), annars det senast skapade först.
function post_cmp(array $a, array $b): int
{
    return strcmp((string) $b['date'], (string) $a['date'])
        ?: ((int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0))
        ?: strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? ''));
}
function published_posts(string $org = ''): array
{
    $p = array_values(array_filter(DB::$d['posts'], fn($x) => !empty($x['published']) && ($org === '' || for_org($x, $org))));
    usort($p, 'post_cmp');
    return $p;
}

// De tre rutorna under bildspelet: Vad hände? Vad behövs? Så kan du hjälpa.
function info_boxes(string $lang): string
{
    $list = page_sections('info');
    if (!$list) return '';
    $out = '';
    foreach ($list as $i => $x) $out .= '<div class="info-box">
      <span class="info-num">' . ($i + 1) . '</span>
      ' . (!empty($x['image']) ? '<img src="' . esc($x['image']) . '" alt="" class="info-img">' : '') . '
      ' . (L($lang, $x, 'heading') !== '' ? '<h2>' . esc(L($lang, $x, 'heading')) . '</h2>' : '') . '
      <div class="prose">' . rich_text(L($lang, $x, 'body')) . '</div>
    </div>';
    return '<section class="wrap info-boxes">' . $out . '</section>';
}

// ---------- Sidor ----------
function view_home(array $ctx, string $org): string
{
    $lang = $ctx['lang'];
    // Ordning: bildspel, text 1 och knapparna, text 2 (med sin bild), rutorna och företagen,
    // resten av texterna och sist dagboksinläggen. Bilderna hör till textblocken under Admin → Texter.
    // (Plats 1 och 2 under Bildspel visas bara om det finns en video kvar där.)
    $secs = page_sections('home');
    $f = $secs[0] ?? null;
    $narrow = fn(array $l) => $l ? '<div class="wrap narrow home-text">' . section_blocks($lang, $l) . '</div>' : '';
    $body = hero_show($lang, $f) . hero_intro($lang, $f) . media_block($lang, 'a') . $narrow(array_slice($secs, 1, 1))
        . info_boxes($lang) . '<div class="wrap">' . ad_slideshow($lang) . '</div>'
        . $narrow(array_slice($secs, 2)) . media_block($lang, 'b') . '
  <section class="wrap feed">
    <div class="feed-head"><div><h2>' . t($lang, 'diary_entries') . '</h2></div>' . org_filter($lang, '/', $org) . '</div>
    ' . post_cards($lang, published_posts($org)) . '
  </section>';
    return layout($ctx, ['active' => 'home', 'body' => $body, 'meta' => ['url' => '/']]);
}

// Beställning av sponsorpaket. $mode 'stod' är den dolda sidan för flergångsstödjare
// (/stod/<kod>), där uppgifterna redan är ifyllda och de bara väljer paket och belopp.
function view_annonser(array $ctx, ?array $renewAd = null, ?string $error = null, array $values = [], string $mode = ''): string
{
    $lang = $ctx['lang'];
    $s = DB::$d['settings']; $O = orgs();
    $pkgs = active_packages();
    $stod = $mode === 'stod' && $renewAd;
    $v = [];
    if ($renewAd) foreach (['company', 'contactName', 'email', 'phone', 'website', 'facebook', 'instagram', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'invoiceEmail', 'payment', 'packageId', 'org', 'recurring'] as $k) $v[$k] = $renewAd[$k] ?? '';
    $v = array_merge($v, array_filter($values, fn($x) => $x !== null));
    $val = fn($k) => esc($v[$k] ?? '');
    $ids = array_column($pkgs, 'id');
    $selPkg = in_array($v['packageId'] ?? '', $ids, true) ? $v['packageId'] : ($pkgs[count($pkgs) - 1]['id'] ?? '');
    $selOrg = isset($O[$v['org'] ?? '']) ? $v['org'] : 'hosianna';
    $pay = ($v['payment'] ?? '') ?: ($O[$selOrg]['swish'] ? 'swish' : 'faktura');
    $recurring = !empty($v['recurring']);
    $orgOpts = implode('', array_map(fn($k) => '
          <label class="org-option">
            <input type="radio" name="org" value="' . $k . '" ' . ($k === $selOrg ? 'checked' : '') . ' data-swish="' . esc($O[$k]['swish']) . '">
            <span class="org-card org-card-' . $k . '"><img src="' . ORG_LOGO[$k] . '" alt=""><strong>' . esc($O[$k]['name']) . '</strong></span>
          </label>', ORGS));
    $pkgOpts = implode('', array_map(fn($p) => '
          <label class="package">
            <input type="radio" name="packageId" value="' . esc($p['id']) . '" ' . ($p['id'] === $selPkg ? 'checked' : '') . ' required data-price="' . (int) $p['price'] . '" data-tier="' . esc($p['tier'] ?? 'stor') . '" data-min-text="' . esc(t($lang, 'err_amount_min', ['p' => kr($p['price'], $lang)])) . '">
            <span class="package-card">
              <span class="package-name">' . esc(L($lang, $p, 'name')) . '</span>
              <span class="package-price">' . esc(price_label($p, $lang)) . '</span>
              <span class="package-vat">' . t($lang, 'vat_free') . '</span>
              <span class="package-desc">' . esc(L($lang, $p, 'description')) . '</span>
            </span>
          </label>', $pkgs));
    $details = '
      <fieldset>
        <legend><span class="step">3</span> ' . t($lang, 'step_ad') . '</legend>
        <div class="grid-2">
          <label class="field">' . t($lang, 'company') . ' *<input name="company" required maxlength="120" value="' . $val('company') . '" autocomplete="organization"></label>
          <label class="field">' . t($lang, 'org_number_req') . ' *<input name="orgNumber" required maxlength="20" placeholder="556677-8899" value="' . $val('orgNumber') . '"><small>' . t($lang, 'org_number_help') . '</small></label>
        </div>
        <label class="field logo-field">' . t($lang, 'logo') . (!empty($renewAd['logo']) ? t($lang, 'logo_keep') : '') . '<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
        <p class="muted small bas-only">' . t($lang, 'logo_help_bas') . '</p>
        <div class="big-only">
          <p class="field-title">' . t($lang, 'links_title') . '</p>
          <div class="grid-3">
            <label class="field">' . t($lang, 'website') . '<input name="website" maxlength="200" placeholder="www.foretaget.se" value="' . $val('website') . '" autocomplete="url"></label>
            <label class="field">Facebook<input name="facebook" maxlength="200" placeholder="facebook.com/foretaget" value="' . $val('facebook') . '"></label>
            <label class="field">Instagram<input name="instagram" maxlength="200" placeholder="instagram.com/foretaget" value="' . $val('instagram') . '"></label>
          </div>
          <small class="muted">' . t($lang, 'links_help') . '</small>
        </div>
      </fieldset>
      <fieldset>
        <legend><span class="step">4</span> ' . t($lang, 'step_contact') . '</legend>
        <div class="grid-2">
          <label class="field">' . t($lang, 'name') . ' *<input name="contactName" required maxlength="120" value="' . $val('contactName') . '" autocomplete="name"></label>
          <label class="field">' . t($lang, 'phone') . '<input name="phone" type="tel" maxlength="40" value="' . $val('phone') . '" autocomplete="tel"></label>
        </div>
        <label class="field">' . t($lang, 'email') . ' *<input name="email" type="email" required maxlength="160" value="' . $val('email') . '" autocomplete="email"><small>' . t($lang, 'email_help') . '</small></label>
      </fieldset>';
    $head = $stod
        ? '<div class="page-head"><div class="wrap narrow"><h1>' . esc(t($lang, 'stod_title', ['c' => $renewAd['company']])) . '</h1><p class="lead">' . esc(t($lang, 'stod_lead')) . '</p></div></div>'
        : page_head($lang, 'annonser', t($lang, 'nav_ads'));
    $body = $head . '
  <div class="wrap narrow">
    ' . ($stod ? '' : sections_html($lang, 'annonser', true)) . '
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form class="order-form" id="bestall" method="post" action="/annonser" enctype="multipart/form-data">
      <input type="hidden" name="nonce" value="' . bin2hex(random_bytes(8)) . '">
      ' . ($renewAd ? '<input type="hidden" name="renewToken" value="' . esc($renewAd['renewToken']) . '">' : '') . ($stod ? '<input type="hidden" name="mode" value="stod">' : '') . '
      <fieldset>
        <legend><span class="step">1</span> ' . t($lang, 'step_org') . '</legend>
        <div class="org-options">' . $orgOpts . '</div>
      </fieldset>
      <fieldset>
        <legend><span class="step">2</span> ' . t($lang, 'step_period') . '</legend>
        <div class="packages">' . $pkgOpts . '</div>
        <div class="grid-2">
          <label class="field amount-field"><span class="amount-label">' . t($lang, 'own_amount_req') . '</span><input type="number" name="amount" min="1" max="1000000" step="1" inputmode="numeric" value="' . $val('amount') . '"><small class="amount-help" data-tpl="' . esc(t($lang, 'own_amount_help', ['p' => '{p}'])) . '">' . t($lang, 'own_amount_help0') . '</small><small class="amount-error" role="alert" hidden></small></label>
        </div>
        <label class="check recurring-check"><input type="checkbox" name="recurring" value="1"' . ($recurring ? ' checked' : '') . '> <span><strong>' . t($lang, 'recurring') . '</strong> <span class="heart-inline" aria-hidden="true">♥</span><br><small class="muted">' . esc(t($lang, 'recurring_help', ['m' => (int) ($s['recurringMonths'] ?? 6)])) . '</small></span></label>
      </fieldset>
      ' . ($stod ? '<details class="stod-details"><summary>' . t($lang, 'stod_edit') . '</summary>' . $details . '</details>' : $details) . '
      <fieldset>
        <legend><span class="step">5</span> ' . t($lang, 'step_payment') . '</legend>
        <div class="pay-options">
          <label class="pay pay-swish"><input type="radio" name="payment" value="swish" ' . ($pay === 'swish' ? 'checked' : '') . '><span><strong>Swish</strong><small class="swish-to" data-to="' . esc(t($lang, 'pay_swish_to')) . '" data-missing="' . esc(t($lang, 'swish_missing')) . '"></small></span></label>
          <label class="pay"><input type="radio" name="payment" value="faktura" ' . ($pay === 'faktura' ? 'checked' : '') . '><span><strong>' . t($lang, 'invoice') . '</strong><small>' . esc(t($lang, 'invoice_terms', ['d' => $s['invoiceDueDays']])) . '</small></span></label>
        </div>
        <div class="invoice-fields" ' . ($pay === 'faktura' ? '' : 'hidden') . '>
          <label class="field">' . t($lang, 'invoice_email') . ' *<input name="invoiceEmail" type="email" maxlength="160" placeholder="faktura@foretaget.se" value="' . $val('invoiceEmail') . '"></label>
          <label class="field">' . t($lang, 'invoice_address') . ' *<textarea name="invoiceAddress" rows="3" maxlength="300">' . $val('invoiceAddress') . '</textarea></label>
          <label class="field">' . t($lang, 'your_ref') . '<input name="invoiceRef" maxlength="80" value="' . $val('invoiceRef') . '"></label>
        </div>
      </fieldset>
      <div class="order-summary">
        <div><span class="muted">' . t($lang, 'to_pay') . '</span><strong class="sum-price" data-cur="' . ($lang === 'en' ? ' SEK' : ' kr') . '" data-locale="' . ($lang === 'en' ? 'en-GB' : 'sv-SE') . '">–</strong></div>
        <button class="btn btn-lg order-submit" type="submit" data-busy="' . esc(t($lang, 'sending_order')) . '">' . t($lang, 'send_order') . '</button>
      </div>
      <p class="muted small">' . t($lang, 'order_note') . '</p>
    </form>
  </div>';
    return layout($ctx, ['title' => $stod ? t($lang, 'stod_title', ['c' => $renewAd['company']]) : t($lang, 'nav_ads'), 'active' => 'annonser', 'body' => $body, 'meta' => $stod ? [] : ['url' => '/annonser']]);
}

function view_sponsorer(array $ctx): string
{
    $lang = $ctx['lang'];
    $ads = paid_order(active_ads());
    $givers = visible_givers();
    $people = '<ul class="giver-list">' . implode('', array_map(fn($g) => '<li><span class="giver-name">' . esc($g['name']) . '</span> <span class="sponsor-org">' . esc(org($g['org'] ?? 'hosianna')['name']) . '</span></li>', $givers)) . '</ul>';
    $body = page_head($lang, 'sponsorer', t($lang, 'sponsors_page_title')) . '
  <div class="wrap">
    ' . sections_html($lang, 'sponsorer', true) . '
    <p class="sponsor-cta"><a class="btn" href="/annonser">' . t($lang, 'advertise_cta') . '</a> <a class="btn btn-ghost" href="/ge">' . t($lang, 'give_now') . '</a></p>
    ' . (!$ads && !$givers ? '<div class="empty-sponsors"><p>' . t($lang, 'no_sponsors') . '</p></div>' : '') . '
    ' . ($ads ? '<section class="sponsor-level"><h2>' . t($lang, 'sponsors_companies') . '</h2>' . sponsor_list($lang, $ads) . '</section>' : '') . '
    ' . ($givers ? '<section class="sponsor-level"><h2>' . t($lang, 'sponsors_private') . '</h2>' . $people . '</section>' : '') . '
  </div>';
    return layout($ctx, ['title' => t($lang, 'nav_sponsors'), 'active' => 'sponsorer', 'body' => $body, 'meta' => ['url' => '/sponsorer']]);
}

function view_tack(array $ctx, array $ad, ?string $qr): string
{
    $lang = $ctx['lang'];
    $s = DB::$d['settings']; $o = org($ad['org']);
    $pkg = null; foreach (DB::$d['packages'] as $p) if ($p['id'] === ($ad['packageId'] ?? null)) $pkg = $p;
    $payBox = $ad['payment'] === 'swish' ? '
      <div class="swish-box">
        ' . ($qr ? '<img src="' . $qr . '" alt="Swish QR" width="200" height="200">' : '') . '
        <div>
          <h2>' . t($lang, 'pay_with_swish') . '</h2>
          <p>' . t($lang, 'scan_qr') . '</p>
          <p class="swish-rows">' . t($lang, 'number') . ': <strong>' . esc($o['swish']) . '</strong> (' . esc($o['name']) . ')<br>' . t($lang, 'amount') . ': <strong>' . kr($ad['price'], $lang) . '</strong><br>' . t($lang, 'message') . ': <strong>' . esc(pay_ref($ad['orderNo'])) . '</strong></p>
        </div>
      </div>' : '
      <div class="swish-box"><div><h2>' . t($lang, 'invoice') . '</h2><p>' . esc(t($lang, 'invoice_text', ['c' => $ad['company'], 'o' => $ad['orgNumber'], 'e' => ($ad['invoiceEmail'] ?? '') ?: $ad['email'], 'd' => $s['invoiceDueDays'], 'r' => pay_ref($ad['orderNo'])])) . '</p></div></div>';
    $body = '
  <div class="page-head"><div class="wrap narrow"><h1>' . t($lang, 'thanks') . '</h1><p class="lead">' . esc(t($lang, 'order_received', ['n' => pay_ref($ad['orderNo']), 'e' => $ad['email']])) . '</p></div></div>
  <div class="wrap narrow">
    <div class="receipt">
      <dl>
        <dt>' . t($lang, 'company') . '</dt><dd>' . esc($ad['company']) . '</dd>
        <dt>' . t($lang, 'org_number_req') . '</dt><dd>' . esc($ad['orgNumber'] ?? '') . '</dd>
        <dt>' . t($lang, 'supporting') . '</dt><dd>' . esc($o['name']) . '</dd>
        <dt>' . t($lang, 'period') . '</dt><dd>' . esc($pkg ? L($lang, $pkg, 'name') : $ad['packageName']) . '</dd>
        <dt>' . t($lang, 'amount') . '</dt><dd>' . kr($ad['price'], $lang) . '</dd>
        ' . (!empty($ad['recurring']) ? '<dt>' . t($lang, 'recurring_badge') . '</dt><dd>' . esc(t($lang, 'recurring_confirm', ['m' => (int) ($s['recurringMonths'] ?? 6)])) . '<span class="heart-preview">' . heart($ad, $lang, 1) . ' ' . t($lang, 'heart_preview') . '</span></dd>' : '') . '
      </dl>' . $payBox . '
    </div>
    <div class="notice mail-tip"><strong>' . t($lang, 'spam_tip_title') . '</strong> ' . esc(t($lang, 'spam_tip')) . '</div>
    <p><a href="/">' . t($lang, 'to_start') . '</a></p>
  </div>';
    return layout($ctx, ['title' => t($lang, 'thanks'), 'active' => 'annonser', 'body' => $body]);
}

// Fler bilder i ett dagboksinlägg: rutnät under texten, klick öppnar bilden stort (js/site.js).
function post_images(string $lang, array $p): string
{
    $imgs = array_values(array_filter($p['images'] ?? []));
    if (!$imgs) return '';
    $n = count($imgs);
    return '<div class="wrap post-images' . ($n === 1 ? ' one' : '') . '" data-lightbox>' . implode('', array_map(fn($src, $i) => '<a href="' . esc($src) . '" class="post-image"><img src="' . esc($src) . '" alt="' . esc(t($lang, 'image_n', ['n' => $i + 1, 't' => $n])) . '" loading="lazy"></a>', $imgs, array_keys($imgs))) . '</div>
    <dialog class="lightbox" aria-label="' . t($lang, 'images') . '">
      <img src="" alt="">
      <button type="button" class="lb-close" aria-label="' . t($lang, 'close') . '">×</button>
      ' . ($n > 1 ? '<button type="button" class="lb-prev" aria-label="' . t($lang, 'prev') . '">‹</button><button type="button" class="lb-next" aria-label="' . t($lang, 'next') . '">›</button><span class="lb-count"></span>' : '') . '
    </dialog>';
}
function view_post(array $ctx, array $p): string
{
    $lang = $ctx['lang'];
    $url = base_url() . '/dagbok/' . $p['id'] . ($lang === 'en' ? '?lang=en' : '');
    $title = L($lang, $p, 'title'); $text = L($lang, $p, 'body');
    $shareText = $title . "\n\n" . plain($text, 600) . "\n\n" . $url;
    $body = '
  <article class="post">
    <div class="wrap narrow">
      <p class="eyebrow"><a href="/">← ' . t($lang, 'nav_diary') . '</a></p>
      <div class="post-meta">' . org_tag($p['org']) . '<time datetime="' . esc($p['date']) . '">' . fmt_date($lang, $p['date']) . '</time></div>
      <h1>' . esc($title) . '</h1>
    </div>
    ' . (!empty($p['image']) ? '<div class="wrap post-hero"><img src="' . esc($p['image']) . '" alt=""></div>' : '') . '
    <div class="wrap narrow">
      <div class="prose">' . rich_text($text) . '</div>
    </div>
    ' . post_images($lang, $p) . '
    <div class="wrap narrow">
      <div class="share" data-url="' . esc($url) . '" data-title="' . esc($title) . '" data-text="' . esc($shareText) . '" data-image="' . esc($p['image'] ?? '') . '">
        <span>' . t($lang, 'share') . ':</span>
        <a class="share-btn" href="https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url) . '" target="_blank" rel="noopener">Facebook</a>
        <button class="share-btn js-native-share" hidden>' . t($lang, 'share_more') . '</button>
        <button class="share-btn js-instagram">Instagram</button>
        <button class="share-btn js-copy">' . t($lang, 'copy_link') . '</button>
      </div>
      <p class="share-hint" hidden></p>
    </div>
  </article>';
    return layout($ctx, ['title' => $title, 'active' => 'home', 'body' => $body, 'meta' => ['type' => 'article', 'ogTitle' => $title, 'description' => plain($text, 200), 'image' => $p['image'] ?? '', 'url' => '/dagbok/' . $p['id']]]);
}

function view_galleri(array $ctx, string $org): string
{
    $lang = $ctx['lang'];
    $items = array_values(array_filter(DB::$d['gallery'], fn($g) => $org === '' || for_org($g, $org)));
    usort($items, fn($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));
    $body = page_head($lang, 'galleri', t($lang, 'nav_gallery')) . '<div class="wrap">' . sections_html($lang, 'galleri', true) . org_filter($lang, '/galleri', $org) . gallery_items($lang, $items, $org) . '</div>';
    return layout($ctx, ['title' => t($lang, 'nav_gallery'), 'active' => 'galleri', 'body' => $body, 'meta' => ['url' => '/galleri']]);
}

function view_org(array $ctx, string $key): string
{
    $lang = $ctx['lang'];
    $o = orgs()[$key];
    $f = page_sections($key)[0] ?? null;
    $body = '
  <section class="org-hero org-hero-' . $key . '">
    <div class="wrap org-hero-inner">
      <img src="' . ($key === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png') . '" alt="' . esc($o['name']) . '" class="org-logo">
      <div><h1>' . esc(L($lang, $f, 'heading') ?: $o['name']) . '</h1><div class="prose">' . rich_text(L($lang, $f, 'body')) . '</div></div>
    </div>
  </section>
  <div class="wrap org-layout">
    <div class="org-main">' . head_img($f) . sections_html($lang, $key, true) . '</div>
    <aside class="support-box">
      <h2>' . t($lang, 'support_title') . '</h2>
      ' . support_buttons($lang, $key) . '
      <h3>' . t($lang, 'contact') . '</h3>
      <p>' . esc($o['address']) . ($o['email'] ? '<br><a href="mailto:' . esc($o['email']) . '">' . esc($o['email']) . '</a>' : '') . ($o['orgNumber'] ? '<br>' . t($lang, 'org_nr') . ' ' . esc($o['orgNumber']) : '') . '</p>
      ' . social_links($o, $lang) . '
    </aside>
  </div>
  ' . (show_gallery() ? '<section class="wrap"><h2>' . t($lang, 'images') . '</h2>' . gallery_items($lang, array_values(array_filter(DB::$d['gallery'], fn($g) => for_org($g, $key))), $key) . '</section>' : '');
    return layout($ctx, ['title' => $o['name'], 'active' => $key, 'body' => $body, 'meta' => ['url' => ORG_PATH[$key]]]);
}

// Ge en gåva: välj organisation, belopp och Swish eller bankgiro.
// Swish-länken öppnar appen med nummer, belopp och meddelande ifyllt (för den som besöker sidan med mobilen).
function swish_link(string $num, int $amount, string $msg): string
{
    return 'swish://payment?data=' . rawurlencode(json_encode(['version' => 1, 'payee' => ['value' => swish_digits($num)], 'amount' => ['value' => $amount], 'message' => ['value' => $msg, 'editable' => true]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
const GIFT_AMOUNTS = [100, 250, 500, 1000, 5000];
// Raderna "Etikett: värde" i uppgifterna för utlandsbetalning som <dt>/<dd>.
function abroad_rows(string $text): string
{
    $rows = '';
    foreach (preg_split('/\R/', trim($text)) as $line) {
        if (trim($line) === '') continue;
        [$label, $value] = str_contains($line, ':') ? array_map('trim', explode(':', $line, 2)) : ['', trim($line)];
        $rows .= '<dt>' . esc($label) . '</dt><dd>' . esc($value) . '</dd>';
    }
    return $rows;
}
// Knappar som leder till rätt sida i stället för kontonummer: företagsannons, gåva och gåva från utlandet.
function support_buttons(string $lang, ?string $org = null): string
{
    $q = $org ? ['org' => $org] : [];
    return '<div class="support-buttons">
      <a class="btn" href="/ge' . ($q ? '?' . http_build_query($q) : '') . '#ge">' . t($lang, 'give_now') . '</a>
      <a class="btn btn-ghost" href="/annonser' . ($q ? '?' . http_build_query($q) : '') . '#bestall">' . t($lang, 'advertise_cta') . '</a>
      ' . (abroad_info($org ?? 'nkc') !== '' ? '<a class="support-abroad" href="/ge?' . http_build_query($q + ['satt' => 'abroad', 'lang' => 'en']) . '#ge">' . t($lang, 'gift_abroad_link') . ' →</a>' : '') . '
    </div>';
}

// Ge en gåva: ett formulär i steg – vem, belopp, betalsätt, uppgifter. Betalningen visas på nästa sida.
function view_gava(array $ctx, array $v = [], ?string $error = null): string
{
    $lang = $ctx['lang'];
    $O = orgs();
    $org = $v['org'] ?? null;
    $amt = $v['amount'] ?? null;
    $preset = $amt === null || in_array($amt, GIFT_AMOUNTS, true);
    $selAmt = $amt ?? 500;
    $method = $v['method'] ?? 'swish';
    $abroad = $lang === 'en' && abroad_info($org ?? 'nkc') !== '';
    if ($method === 'abroad' && !$abroad) $method = 'bankgiro';
    $orgOpts = implode('', array_map(fn($k) => '
          <label class="org-option">
            <input type="radio" name="org" value="' . $k . '" required' . ($org === $k ? ' checked' : '') . '>
            <span class="org-card org-card-' . $k . '"><img src="' . ORG_LOGO[$k] . '" alt=""><strong>' . esc($O[$k]['name']) . '</strong></span>
          </label>', ORGS));
    $amts = implode('', array_map(fn($a) => '<label class="amount"><input type="radio" name="belopp" value="' . $a . '"' . ($preset && $a === $selAmt ? ' checked' : '') . '><span>' . kr($a, $lang) . '</span></label>', GIFT_AMOUNTS));
    $meth = fn($val, $label) => '<label class="amount"><input type="radio" name="satt" value="' . $val . '"' . ($method === $val ? ' checked' : '') . '><span>' . $label . '</span></label>';
    $body = page_head($lang, 'gava', t($lang, 'give_gift')) . '
  <div class="wrap narrow" id="ge">
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form class="gift-form" method="post" action="/ge">
      <fieldset class="gift-step"><legend><span class="step-num">1</span>' . t($lang, 'gift_choose_org') . '</legend>
        <div class="org-options">' . $orgOpts . '</div>
      </fieldset>
      <fieldset class="gift-step"><legend><span class="step-num">2</span>' . t($lang, 'gift_amount') . '</legend>
        <div class="amounts">' . $amts . '
          <label class="amount amount-other"><input type="radio" name="belopp" value="other"' . ($preset ? '' : ' checked') . '><span>' . t($lang, 'gift_other') . '</span></label></div>
        <label class="field other-field">' . t($lang, 'gift_other') . ' (kr)<input type="number" name="annat" min="1" max="1000000" step="1" inputmode="numeric" value="' . ($preset ? '' : (int) $amt) . '"></label>
      </fieldset>
      <fieldset class="gift-step"><legend><span class="step-num">3</span>' . t($lang, 'gift_method') . '</legend>
        <div class="amounts gift-methods">' . $meth('swish', 'Swish') . $meth('bankgiro', t($lang, 'bankgiro')) . ($abroad ? $meth('abroad', t($lang, 'gift_abroad')) : '') . '</div>
        ' . ($lang === 'sv' && abroad_info('nkc') !== '' ? '<p class="muted small gift-abroad-q">' . t($lang, 'gift_abroad_q') . ' <a href="/ge?' . http_build_query(array_filter(['org' => $org, 'satt' => 'abroad', 'lang' => 'en'])) . '#ge">' . t($lang, 'gift_abroad_link') . ' →</a></p>' : '') . '
      </fieldset>
      <fieldset class="gift-step"><legend><span class="step-num">4</span>' . t($lang, 'gift_details') . '</legend>
        <label class="field">' . t($lang, 'gift_email') . ' *<input type="email" name="epost" required maxlength="160" autocomplete="email" value="' . esc($v['email'] ?? '') . '"><small>' . t($lang, 'gift_email_help') . '</small></label>
        <label class="field">' . t($lang, 'gift_name') . '<input name="namn" maxlength="80" autocomplete="name" value="' . esc($v['name'] ?? '') . '"></label>
        <label class="check"><input type="checkbox" name="visa" value="1"' . (!empty($v['show']) ? ' checked' : '') . '> <span>' . t($lang, 'gift_show_name') . '<br><small class="muted">' . t($lang, 'gift_show_name_help') . '</small></span></label>
        <label class="check"><input type="checkbox" name="manad" value="1"' . (!empty($v['monthly']) ? ' checked' : '') . '> <span>' . t($lang, 'gift_monthly') . '<br><small class="muted">' . t($lang, 'gift_monthly_help') . '</small></span></label>
      </fieldset>
      <button class="btn btn-lg" type="submit">' . t($lang, 'gift_submit') . '</button>
    </form>
  </div>';
    return layout($ctx, ['title' => t($lang, 'give_gift'), 'active' => 'gava', 'body' => $body, 'meta' => ['url' => '/ge']]);
}

// Sidan efter gåvoformuläret: betalningsinformationen för det valda betalsättet.
function view_gift_pay(array $ctx, array $g): string
{
    $lang = $ctx['lang'];
    $o = org($g['org']); $amount = (int) $g['amount']; $msg = pay_ref($g['orderNo']);
    $rows = fn(array $r) => '<dl class="pay-rows">' . implode('', array_map(fn($x) => '<dt>' . $x[0] . '</dt><dd>' . $x[1] . '</dd>', $r)) . '</dl>';
    $common = [[t($lang, 'gift_to'), esc($o['name'])], [t($lang, 'amount'), '<strong>' . kr($amount, $lang) . '</strong>'], [t($lang, 'message'), '<strong>' . esc($msg) . '</strong>']];
    if ($g['method'] === 'abroad') {
        $info = abroad_info($g['org']);
        $pay = '<h2>' . t($lang, 'gift_abroad_title') . '</h2><div class="prose">' . rich_text(t($lang, 'gift_abroad_text', ['m' => $msg])) . '</div>'
            . ($info !== '' ? '<dl class="pay-rows abroad-rows">' . abroad_rows($info) . '</dl>' : '') . $rows($common);
    } elseif ($g['method'] === 'bankgiro') {
        $pay = '<h2>' . t($lang, 'gift_bg_title') . '</h2>'
            . ($o['bankgiro'] ? '<div class="prose">' . rich_text(t($lang, 'gift_bg_text', ['bg' => $o['bankgiro'], 'o' => $o['name'], 'm' => $msg])) . '</div>' . $rows(array_merge([[t($lang, 'bankgiro'), '<strong>' . esc($o['bankgiro']) . '</strong>']], $common)) : '<p>' . t($lang, 'gift_no_bg') . '</p>');
    } else {
        $num = swish_digits((string) $o['swish']);
        $qr = $num ? QR::svgDataUrl("C$num;$amount;$msg;0") : null;
        $pay = $o['swish']
            ? '<div class="swish-box">' . ($qr ? '<img src="' . $qr . '" alt="Swish QR" width="220" height="220">' : '') . '<div>
                <h2>' . t($lang, 'gift_swish_title') . '</h2><p>' . t($lang, 'gift_scan') . '</p>'
                . $rows(array_merge([[t($lang, 'number'), '<strong>' . esc($o['swish']) . '</strong>']], $common))
                . '<a class="btn swish-app" href="' . esc(swish_link($o['swish'], $amount, $msg)) . '">' . t($lang, 'open_swish') . '</a></div></div>'
            : '<p>' . t($lang, 'gift_no_swish') . '</p>';
    }
    $notes = '<p>' . t($lang, 'gift_mail_sent', ['e' => '<strong>' . esc($g['email'] ?? '') . '</strong>']) . '</p>'
        . (!empty($g['show']) ? '<p>' . t($lang, 'gift_show_note') . '</p>' : '')
        . (!empty($g['monthly']) ? '<p>' . t($lang, 'gift_monthly_note') . '</p>' : '');
    $body = '<div class="page-head"><div class="wrap narrow"><h1>' . t($lang, 'gift_thanks') . '</h1></div></div>
  <div class="wrap narrow">
    <div class="gift-result" id="betala">' . $pay . '</div>
    <div class="prose gift-notes">' . $notes . '</div>
    <p><a href="/">' . t($lang, 'to_start') . '</a></p>
  </div>';
    return layout($ctx, ['title' => t($lang, 'gift_thanks'), 'active' => 'gava', 'body' => $body]);
}

// Bekräfta att månadsmejlen ska avslutas (knappen skickar POST).
function view_gift_stop(array $ctx, array $g): string
{
    $lang = $ctx['lang'];
    if (!empty($g['monthlyStoppedAt']) || empty($g['monthly'])) return view_simple($ctx, t($lang, 'gift_stop_done'), '<p>' . t($lang, 'gift_stop_done_text') . '</p>');
    return view_simple($ctx, t($lang, 'gift_stop_title'), '<p>' . t($lang, 'gift_stop_text', ['o' => esc(org($g['org'])['name'])]) . '</p>
      <form method="post"><button class="btn" type="submit">' . t($lang, 'gift_stop_btn') . '</button></form>');
}

// Avsluta månadsmejlen genom att skriva in sin e-postadress (när länken saknas eller inte fungerar).
function view_gift_stop_email(array $ctx, ?string $error = null, string $email = ''): string
{
    $lang = $ctx['lang'];
    return view_simple($ctx, t($lang, 'gift_stop_title'), ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '')
        . '<p>' . t($lang, 'gift_stop_email_text') . '</p>
      <form method="post" action="/ge/avsluta" class="stop-form">
        <label class="field">' . t($lang, 'gift_email') . ' *<input type="email" name="epost" required maxlength="160" autocomplete="email" value="' . esc($email) . '"></label>
        <button class="btn" type="submit">' . t($lang, 'gift_stop_btn') . '</button>
      </form>');
}

function view_simple(array $ctx, string $title, string $html): string
{
    return layout($ctx, ['title' => $title, 'body' => '<div class="page-head"><div class="wrap narrow"><h1>' . esc($title) . '</h1>' . $html . '</div></div>']);
}
function view_not_found(array $ctx): string { return view_simple($ctx, t($ctx['lang'], 'not_found'), '<p><a href="/">' . t($ctx['lang'], 'to_start') . '</a></p>'); }
