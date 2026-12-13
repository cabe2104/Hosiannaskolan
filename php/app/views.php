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
const ORG_PATH = ['hosianna' => '/hosiannaskolan', 'nkc' => '/nkc'];
const ORG_LOGO = ['hosianna' => '/img/hosianna-mark.png', 'nkc' => '/img/nkc-logo.png'];
const NAV = [
    ['/', 'nav_diary', 'home'], ['/annonser', 'nav_ads', 'annonser'], ['/galleri', 'nav_gallery', 'galleri'],
    ['/hosiannaskolan', 'nav_hosianna', 'hosianna'], ['/nkc', 'nav_nkc', 'nkc'], ['/ge', 'nav_give', 'gava'],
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
    $nav = implode('', array_map(fn($n) => '<a href="' . $n[0] . '"' . ($n[2] === $active ? ' aria-current="page"' : '') . ' class="tab-' . $n[2] . '">' . t($lang, $n[1]) . '</a>', NAV));
    $footer = '';
    foreach (ORGS as $k) {
        $og = orgs()[$k];
        $pay = $og['swish']
            ? '<p>' . t($lang, 'swish') . ': <strong>' . esc($og['swish']) . '</strong>' . ($og['bankgiro'] ? '<br>' . t($lang, 'bankgiro') . ': <strong>' . esc($og['bankgiro']) . '</strong>' : '') . '</p>'
            : ($og['bankgiro'] ? '<p>' . t($lang, 'bankgiro') . ': <strong>' . esc($og['bankgiro']) . '</strong></p>' : '');
        $footer .= '<div class="footer-org">
        <a href="' . ORG_PATH[$k] . '" class="footer-logo footer-logo-' . $k . '"><img src="' . ($k === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png') . '" alt="' . esc($og['name']) . '"></a>
        <p>' . esc($og['address']) . ($og['email'] ? '<br><a href="mailto:' . esc($og['email']) . '">' . esc($og['email']) . '</a>' : '') . ($og['phone'] ? '<br>' . esc($og['phone']) : '') . '</p>
        ' . $pay . social_links($og, $lang) . '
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
function social_links(array $o, string $lang): string
{
    $links = array_filter([['website', $o['website'] ?? '', t($lang, 'website')], ['facebook', $o['facebook'] ?? '', 'Facebook'], ['instagram', $o['instagram'] ?? '', 'Instagram']], fn($l) => $l[1] !== '');
    if (!$links) return '';
    return '<p class="social">' . implode('', array_map(fn($l) => '<a class="social-icon social-' . $l[0] . '" href="' . esc(ext_url($l[1])) . '" target="_blank" rel="noopener" aria-label="' . esc($l[2] . ' – ' . $o['name']) . '" title="' . esc($l[2]) . '">' . ICONS[$l[0]] . '</a>', $links)) . '</p>';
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
    if ($skipFirst) $list = array_slice($list, 1);
    return implode('', array_map(fn($x) => '
    <section class="text-section' . (!empty($x['image']) ? ' has-image' : '') . '">
      ' . (!empty($x['image']) ? '<img src="' . esc($x['image']) . '" alt="" class="section-img">' : '') . '
      <div>' . (L($lang, $x, 'heading') !== '' ? '<h2>' . esc(L($lang, $x, 'heading')) . '</h2>' : '') . '<div class="prose">' . rich_text(L($lang, $x, 'body')) . '</div></div>
    </section>', $list));
}
function page_head(string $lang, string $page, string $fallback): string
{
    $f = page_sections($page)[0] ?? null;
    return '<div class="page-head"><div class="wrap narrow"><h1>' . esc(L($lang, $f, 'heading') ?: $fallback) . '</h1>' . ($f ? '<div class="lead prose">' . rich_text(L($lang, $f, 'body')) . '</div>' : '') . '</div></div>';
}

function active_ads(): array
{
    $d = today();
    $ads = array_values(array_filter(DB::$d['ads'], fn($a) => $a['status'] === 'aktiv' && ($a['startDate'] ?? '') <= $d && ($a['endDate'] ?? '') > $d));
    usort($ads, fn($a, $b) => ((int) $b['price'] <=> (int) $a['price']) ?: strcasecmp((string) $a['company'], (string) $b['company']));
    return $ads;
}
function ad_href(array $a): string { return !empty($a['website']) ? ext_url($a['website']) : ''; }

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
    $pkgs = array_filter(DB::$d['packages'], fn($p) => !empty($p['active']));
    $minPrice = $pkgs ? min(array_map(fn($p) => (int) $p['price'], $pkgs)) : null;
    $slides = array_map(function ($a) use ($lang) {
        $href = ad_href($a); $o = org($a['org'] ?? 'hosianna');
        return '<li class="slide">
      <div class="slide-logo">' . (!empty($a['logo']) ? '<img src="' . esc($a['logo']) . '" alt="' . esc($a['company']) . '">' : '<span class="slide-name">' . esc($a['company']) . '</span>') . '</div>
      <div class="slide-info">
        <strong>' . esc($a['company']) . '</strong>
        ' . (!empty($a['adText']) ? '<span>' . esc($a['adText']) . '</span>' : '') . '
        <span class="slide-org">' . t($lang, 'supports') . ' ' . esc($o['name']) . '</span>
        ' . ($href ? '<a href="' . esc($href) . '" target="_blank" rel="noopener sponsored">' . t($lang, 'visit_site') . ' →</a>' : '') . '
      </div>
    </li>';
    }, active_ads());
    $slides[] = '<li class="slide slide-cta">
      <div class="slide-info"><strong>' . t($lang, 'your_ad_here') . '</strong><span>' . t($lang, 'your_ad_here_text') . '</span>
      <a class="btn btn-sm" href="/annonser">' . t($lang, 'advertise_cta') . ($minPrice ? ' – ' . t($lang, 'from') . ' ' . kr($minPrice, $lang) : '') . '</a></div>
    </li>';
    return '<section class="slideshow" data-carousel aria-roledescription="carousel" aria-label="' . esc(t($lang, 'sponsors')) . '" data-interval="' . ((int) DB::$d['settings']['slideSeconds'] ?: 5) . '">
    <div class="slideshow-head"><h2>' . t($lang, 'sponsors') . '</h2><a href="/annonser">' . t($lang, 'become_sponsor') . '</a></div>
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
        $imgs .= '<li class="slide hero-slide"><img src="' . esc($s['image']) . '" alt="' . esc(L($lang, $s, 'caption')) . '" ' . ($i ? 'loading="lazy"' : 'fetchpriority="high"') . '></li>';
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
    $first = preg_split('/\n{2,}/', L($lang, $f, 'body'))[0] ?? '';
    return '<section class="wrap narrow hero-intro">
    ' . ($first !== '' ? '<div class="prose lead">' . rich_text($first) . '</div>' : '') . '
    <div class="hero-cta">
      <a class="btn" href="/ge">' . t($lang, 'give_now') . '</a>
      <a class="btn btn-ghost" href="/annonser">' . t($lang, 'advertise_cta') . '</a>
    </div>
  </section>';
}

function yt_id(?string $u): ?string
{
    return preg_match('#(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{11})#', (string) $u, $m) ? $m[1] : null;
}
function media_block(string $lang, string $slot): string
{
    $m = DB::$d['homeMedia'][$slot] ?? null;
    if (!$m || empty($m['src'])) return '';
    $cap = L($lang, $m, 'caption');
    if ($m['type'] === 'youtube' && ($yt = yt_id($m['src']))) $inner = '<div class="media-embed"><iframe src="https://www.youtube-nocookie.com/embed/' . $yt . '?rel=0" title="' . esc($cap ?: 'Video') . '" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>';
    elseif ($m['type'] === 'video') $inner = '<video src="' . esc($m['src']) . '" playsinline preload="metadata" ' . (!empty($m['autoplay']) ? 'autoplay muted loop' : 'controls') . '></video>';
    else $inner = '<img src="' . esc($m['src']) . '" alt="' . esc($cap) . '" loading="lazy">';
    return '<figure class="wrap media-block media-' . $slot . '">' . $inner . ($cap !== '' ? '<figcaption>' . esc($cap) . '</figcaption>' : '') . '</figure>';
}

function sponsor_grid(string $lang): string
{
    $ads = active_ads();
    if (!$ads) return '';
    return '<h2>' . t($lang, 'sponsors') . '</h2><ul class="sponsor-grid">' . implode('', array_map(function ($a) {
        $href = ad_href($a);
        $inner = !empty($a['logo']) ? '<img src="' . esc($a['logo']) . '" alt="' . esc($a['company']) . '">' : '<span class="sponsor-name">' . esc($a['company']) . '</span>';
        return '<li class="sponsor">' . ($href ? '<a href="' . esc($href) . '" target="_blank" rel="noopener sponsored">' : '<div>') . $inner . (!empty($a['adText']) ? '<span class="sponsor-text">' . esc($a['adText']) . '</span>' : '') . ($href ? '</a>' : '</div>') . '</li>';
    }, $ads)) . '</ul>';
}

function org_tag(?string $org): string { return '<span class="tag tag-' . esc($org) . '">' . ($org === 'nkc' ? 'NKC' : 'Hosiannaskolan') . '</span>'; }

function post_cards(string $lang, array $posts): string
{
    if (!$posts) return '<p class="muted">' . t($lang, 'no_posts') . '</p>';
    return '<div class="post-grid">' . implode('', array_map(fn($p) => '
    <article class="post-card">
      <a href="/dagbok/' . esc($p['id']) . '">
        ' . (!empty($p['image']) ? '<img src="' . esc($p['image']) . '" alt="" loading="lazy">' : '<div class="post-card-ph ph-' . esc($p['org']) . '"><img src="' . (ORG_LOGO[$p['org']] ?? ORG_LOGO['hosianna']) . '" alt=""></div>') . '
        <div class="post-card-body">
          <div class="post-meta"><time datetime="' . esc($p['date']) . '">' . fmt_date($lang, $p['date']) . '</time>' . org_tag($p['org']) . '</div>
          <h3>' . esc(L($lang, $p, 'title')) . '</h3>
          <p>' . esc(plain(L($lang, $p, 'body'), 140)) . '</p>
        </div>
      </a>
    </article>', $posts)) . '</div>';
}

function gallery_items(string $lang, array $items): string
{
    if (!$items) return '<p class="muted">' . t($lang, 'no_images') . '</p>';
    return '<div class="gallery">' . implode('', array_map(function ($g) use ($lang) {
        $title = L($lang, $g, 'title'); $cap = L($lang, $g, 'caption');
        $media = (!empty($g['before']) && !empty($g['after']))
            ? '<div class="compare" style="--pos:50%"><img src="' . esc($g['after']) . '" alt="' . t($lang, 'after') . '" class="compare-after"><div class="compare-before-wrap"><img src="' . esc($g['before']) . '" alt="' . t($lang, 'before') . '"></div><span class="lbl lbl-before">' . t($lang, 'before') . '</span><span class="lbl lbl-after">' . t($lang, 'after') . '</span><input type="range" min="0" max="100" value="50" aria-label="' . esc(t($lang, 'compare')) . '"></div>'
            : '<div class="single"><img src="' . esc($g['before'] ?: $g['after']) . '" alt="' . esc($title) . '" loading="lazy"><span class="lbl lbl-before">' . t($lang, !empty($g['before']) ? 'before' : 'after') . '</span></div>';
        return '<figure class="gallery-item">' . $media . '<figcaption><span class="post-meta">' . org_tag($g['org']) . '</span><strong>' . esc($title) . '</strong>' . ($cap !== '' ? '<span>' . esc($cap) . '</span>' : '') . '</figcaption></figure>';
    }, $items)) . '</div>';
}

function org_filter(string $lang, string $base, string $current): string
{
    $opts = [['', t($lang, 'all')], ['hosianna', 'Hosiannaskolan'], ['nkc', 'Nordanstigs Kristna Center']];
    return '<nav class="chips" aria-label="Filter">' . implode('', array_map(fn($o) => '<a href="' . $base . ($o[0] !== '' ? '?org=' . $o[0] : '') . '"' . ($current === $o[0] ? ' aria-current="true"' : '') . '>' . esc($o[1]) . '</a>', $opts)) . '</nav>';
}

function published_posts(string $org = ''): array
{
    $p = array_values(array_filter(DB::$d['posts'], fn($x) => !empty($x['published']) && ($org === '' || $x['org'] === $org)));
    usort($p, fn($a, $b) => strcmp((string) $b['date'], (string) $a['date']));
    return $p;
}

// Insamlingsmätare: visas bara när admin har angett ett mål.
function goal_meter(string $lang, string $key, bool $link = true): string
{
    $o = orgs()[$key];
    $goal = (float) ($o['goal'] ?? 0); $raised = max(0, (float) ($o['raised'] ?? 0));
    if (!$goal) return '';
    $pct = (int) min(100, round($raised / $goal * 100));
    return '<div class="meter meter-' . $key . '">
    <div class="meter-top"><strong>' . esc($o['name']) . '</strong><span>' . $pct . ' %</span></div>
    <div class="meter-bar" role="progressbar" aria-valuemin="0" aria-valuemax="' . $goal . '" aria-valuenow="' . $raised . '" aria-label="' . esc(t($lang, 'fundraising') . ' ' . $o['name']) . '"><span style="width:' . $pct . '%"></span></div>
    <div class="meter-sub"><span>' . esc(t($lang, 'raised_of', ['r' => kr($raised, $lang), 'g' => kr($goal, $lang)])) . '</span>' . (!empty($o['raisedDate']) ? '<span class="muted">' . esc(t($lang, 'raised_updated', ['d' => fmt_date($lang, $o['raisedDate'])])) . '</span>' : '') . '</div>
    ' . ($link ? '<a class="btn btn-sm" href="/ge?org=' . $key . '#ge">' . t($lang, 'give_now') . '</a>' : '') . '
  </div>';
}
function goal_meters(string $lang): string
{
    $m = array_filter(array_map(fn($k) => goal_meter($lang, $k), ORGS));
    return $m ? '<section class="wrap meters"><h2>' . t($lang, 'fundraising') . '</h2><div class="meter-grid">' . implode('', $m) . '</div></section>' : '';
}
// De tre rutorna under bildspelet: Vad hände? Vad behövs? Så kan du hjälpa.
function info_boxes(string $lang): string
{
    $list = page_sections('info');
    if (!$list) return '';
    $out = '';
    foreach ($list as $i => $x) $out .= '<div class="info-box">
      <span class="info-num">' . ($i + 1) . '</span>
      ' . (L($lang, $x, 'heading') !== '' ? '<h2>' . esc(L($lang, $x, 'heading')) . '</h2>' : '') . '
      <div class="prose">' . rich_text(L($lang, $x, 'body')) . '</div>
    </div>';
    return '<section class="wrap info-boxes">' . $out . '</section>';
}

// ---------- Sidor ----------
function view_home(array $ctx, string $org): string
{
    $lang = $ctx['lang'];
    $f = page_sections('home')[0] ?? null;
    $rest = implode("\n\n", array_slice(preg_split('/\n{2,}/', L($lang, $f, 'body')), 1));
    $body = hero_show($lang, $f) . hero_intro($lang, $f) . media_block($lang, 'a') . info_boxes($lang) . goal_meters($lang) . media_block($lang, 'b')
        . '<div class="wrap">' . ad_slideshow($lang) . '</div>
  <div class="wrap narrow">' . sections_html($lang, 'home', true) . '</div>
  <section class="wrap feed">
    <div class="feed-head"><div><h2>' . t($lang, 'diary_entries') . '</h2>' . ($rest !== '' ? '<div class="prose feed-lead">' . rich_text($rest) . '</div>' : '') . '</div>' . org_filter($lang, '/', $org) . '</div>
    ' . post_cards($lang, published_posts($org)) . '
  </section>';
    return layout($ctx, ['active' => 'home', 'body' => $body, 'meta' => ['url' => '/']]);
}

function view_annonser(array $ctx, ?array $renewAd = null, ?string $error = null, array $values = []): string
{
    $lang = $ctx['lang'];
    $s = DB::$d['settings']; $O = orgs();
    $pkgs = array_values(array_filter(DB::$d['packages'], fn($p) => !empty($p['active'])));
    usort($pkgs, fn($a, $b) => (int) $a['months'] <=> (int) $b['months']);
    $v = [];
    if ($renewAd) foreach (['company', 'contactName', 'email', 'phone', 'website', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'payment', 'packageId', 'org'] as $k) $v[$k] = $renewAd[$k] ?? '';
    $v = array_merge($v, array_filter($values, fn($x) => $x !== null));
    $val = fn($k) => esc($v[$k] ?? '');
    $selPkg = ($v['packageId'] ?? '') ?: ($pkgs[0]['id'] ?? '');
    $selOrg = ($v['org'] ?? '') ?: 'hosianna';
    $pay = ($v['payment'] ?? '') ?: ($O[$selOrg]['swish'] ? 'swish' : 'faktura');
    $orgOpts = implode('', array_map(fn($k) => '
          <label class="org-option">
            <input type="radio" name="org" value="' . $k . '" ' . ($k === $selOrg ? 'checked' : '') . ' data-swish="' . esc($O[$k]['swish']) . '">
            <span class="org-card org-card-' . $k . '"><img src="' . ORG_LOGO[$k] . '" alt=""><strong>' . esc($O[$k]['name']) . '</strong></span>
          </label>', ORGS));
    $pkgOpts = implode('', array_map(fn($p) => '
          <label class="package">
            <input type="radio" name="packageId" value="' . esc($p['id']) . '" ' . ($p['id'] === $selPkg ? 'checked' : '') . ' required data-price="' . (int) $p['price'] . '">
            <span class="package-card">
              <span class="package-name">' . esc(L($lang, $p, 'name')) . '</span>
              <span class="package-price">' . kr($p['price'], $lang) . '</span>
              <span class="package-desc">' . esc(L($lang, $p, 'description')) . '</span>
            </span>
          </label>', $pkgs));
    $body = page_head($lang, 'annonser', t($lang, 'nav_ads')) . '
  <div class="wrap narrow">
    ' . sections_html($lang, 'annonser', true) . sponsor_grid($lang) . '
    ' . ($renewAd ? '<div class="notice">' . esc(t($lang, 'renewing', ['c' => $renewAd['company'], 'd' => fmt_date($lang, $renewAd['endDate'])])) . '</div>' : '') . '
    ' . ($error ? '<div class="notice notice-error" role="alert">' . esc($error) . '</div>' : '') . '
    <form class="order-form" id="bestall" method="post" action="/annonser" enctype="multipart/form-data">
      ' . ($renewAd ? '<input type="hidden" name="renewToken" value="' . esc($renewAd['renewToken']) . '">' : '') . '
      <fieldset>
        <legend><span class="step">1</span> ' . t($lang, 'step_org') . '</legend>
        <div class="org-options">' . $orgOpts . '</div>
      </fieldset>
      <fieldset>
        <legend><span class="step">2</span> ' . t($lang, 'step_period') . '</legend>
        <div class="packages">' . $pkgOpts . '</div>
        ' . ($renewAd ? '' : '<label class="field field-sm">' . t($lang, 'start_date') . '<input type="date" name="startDate" value="' . esc(($v['startDate'] ?? '') ?: today()) . '" min="' . today() . '"></label>') . '
      </fieldset>
      <fieldset>
        <legend><span class="step">3</span> ' . t($lang, 'step_ad') . '</legend>
        <div class="grid-2">
          <label class="field">' . t($lang, 'company') . ' *<input name="company" required maxlength="120" value="' . $val('company') . '" autocomplete="organization"></label>
          <label class="field">' . t($lang, 'website') . '<input name="website" maxlength="200" placeholder="www.foretaget.se" value="' . $val('website') . '" autocomplete="url"></label>
        </div>
        <label class="field">' . t($lang, 'ad_text') . '<input name="adText" maxlength="90" placeholder="' . esc(t($lang, 'ad_text_ph')) . '" value="' . $val('adText') . '"></label>
        <label class="field">' . t($lang, 'logo') . (!empty($renewAd['logo']) ? t($lang, 'logo_keep') : '') . '<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
      </fieldset>
      <fieldset>
        <legend><span class="step">4</span> ' . t($lang, 'step_contact') . '</legend>
        <div class="grid-2">
          <label class="field">' . t($lang, 'name') . ' *<input name="contactName" required maxlength="120" value="' . $val('contactName') . '" autocomplete="name"></label>
          <label class="field">' . t($lang, 'phone') . '<input name="phone" type="tel" maxlength="40" value="' . $val('phone') . '" autocomplete="tel"></label>
        </div>
        <label class="field">' . t($lang, 'email') . ' *<input name="email" type="email" required maxlength="160" value="' . $val('email') . '" autocomplete="email"><small>' . t($lang, 'email_help') . '</small></label>
      </fieldset>
      <fieldset>
        <legend><span class="step">5</span> ' . t($lang, 'step_payment') . '</legend>
        <div class="pay-options">
          <label class="pay pay-swish"><input type="radio" name="payment" value="swish" ' . ($pay === 'swish' ? 'checked' : '') . '><span><strong>Swish</strong><small class="swish-to" data-to="' . esc(t($lang, 'pay_swish_to')) . '" data-missing="' . esc(t($lang, 'swish_missing')) . '"></small></span></label>
          <label class="pay"><input type="radio" name="payment" value="faktura" ' . ($pay === 'faktura' ? 'checked' : '') . '><span><strong>' . t($lang, 'invoice') . '</strong><small>' . esc(t($lang, 'invoice_terms', ['d' => $s['invoiceDueDays']])) . '</small></span></label>
        </div>
        <div class="invoice-fields" ' . ($pay === 'faktura' ? '' : 'hidden') . '>
          <div class="grid-2">
            <label class="field">' . t($lang, 'org_number_req') . ' *<input name="orgNumber" maxlength="20" placeholder="556677-8899" value="' . $val('orgNumber') . '"></label>
            <label class="field">' . t($lang, 'your_ref') . '<input name="invoiceRef" maxlength="80" value="' . $val('invoiceRef') . '"></label>
          </div>
          <label class="field">' . t($lang, 'invoice_address') . ' *<textarea name="invoiceAddress" rows="3" maxlength="300">' . $val('invoiceAddress') . '</textarea></label>
        </div>
      </fieldset>
      <div class="order-summary">
        <div><span class="muted">' . t($lang, 'to_pay') . '</span><strong class="sum-price" data-cur="' . ($lang === 'en' ? ' SEK' : ' kr') . '" data-locale="' . ($lang === 'en' ? 'en-GB' : 'sv-SE') . '">–</strong></div>
        <button class="btn btn-lg" type="submit">' . t($lang, 'send_order') . '</button>
      </div>
      <p class="muted small">' . t($lang, 'order_note') . '</p>
    </form>
  </div>';
    return layout($ctx, ['title' => t($lang, 'nav_ads'), 'active' => 'annonser', 'body' => $body, 'meta' => ['url' => '/annonser']]);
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
          <p class="swish-rows">' . t($lang, 'number') . ': <strong>' . esc($o['swish']) . '</strong> (' . esc($o['name']) . ')<br>' . t($lang, 'amount') . ': <strong>' . kr($ad['price'], $lang) . '</strong><br>' . t($lang, 'message') . ': <strong>' . t($lang, 'ad_word') . ' ' . (int) $ad['orderNo'] . '</strong></p>
        </div>
      </div>' : '
      <div class="swish-box"><div><h2>' . t($lang, 'invoice') . '</h2><p>' . esc(t($lang, 'invoice_text', ['c' => $ad['company'], 'o' => $ad['orgNumber'], 'd' => $s['invoiceDueDays']])) . '</p></div></div>';
    $body = '
  <div class="page-head"><div class="wrap narrow"><h1>' . t($lang, 'thanks') . '</h1><p class="lead">' . esc(t($lang, 'order_received', ['n' => $ad['orderNo'], 'e' => $ad['email']])) . '</p></div></div>
  <div class="wrap narrow">
    <div class="receipt">
      <dl>
        <dt>' . t($lang, 'company') . '</dt><dd>' . esc($ad['company']) . '</dd>
        <dt>' . t($lang, 'supporting') . '</dt><dd>' . esc($o['name']) . '</dd>
        <dt>' . t($lang, 'period') . '</dt><dd>' . esc($pkg ? L($lang, $pkg, 'name') : $ad['packageName']) . ' · ' . fmt_date($lang, $ad['startDate']) . ' – ' . fmt_date($lang, $ad['endDate']) . '</dd>
        <dt>' . t($lang, 'amount') . '</dt><dd>' . kr($ad['price'], $lang) . '</dd>
      </dl>' . $payBox . '
    </div>
    <p><a href="/">' . t($lang, 'to_start') . '</a></p>
  </div>';
    return layout($ctx, ['title' => t($lang, 'thanks'), 'active' => 'annonser', 'body' => $body]);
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
    $items = array_values(array_filter(DB::$d['gallery'], fn($g) => $org === '' || $g['org'] === $org));
    usort($items, fn($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));
    $body = page_head($lang, 'galleri', t($lang, 'nav_gallery')) . '<div class="wrap">' . sections_html($lang, 'galleri', true) . org_filter($lang, '/galleri', $org) . gallery_items($lang, $items) . '</div>';
    return layout($ctx, ['title' => t($lang, 'nav_gallery'), 'active' => 'galleri', 'body' => $body, 'meta' => ['url' => '/galleri']]);
}

function view_org(array $ctx, string $key): string
{
    $lang = $ctx['lang'];
    $o = orgs()[$key];
    $f = page_sections($key)[0] ?? null;
    $pay = array_filter([$o['swish'] ? [t($lang, 'swish'), $o['swish']] : null, $o['bankgiro'] ? [t($lang, 'bankgiro'), $o['bankgiro']] : null]);
    $body = '
  <section class="org-hero org-hero-' . $key . '">
    <div class="wrap org-hero-inner">
      <img src="' . ($key === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png') . '" alt="' . esc($o['name']) . '" class="org-logo">
      <div><h1>' . esc(L($lang, $f, 'heading') ?: $o['name']) . '</h1><div class="prose">' . rich_text(L($lang, $f, 'body')) . '</div></div>
    </div>
  </section>
  <div class="wrap org-layout">
    <div class="org-main">' . sections_html($lang, $key, true) . '</div>
    <aside class="support-box">
      <h2>' . t($lang, 'give_gift') . '</h2>
      ' . goal_meter($lang, $key, false) . '
      ' . ($pay ? '<dl>' . implode('', array_map(fn($x) => '<dt>' . $x[0] . '</dt><dd>' . esc($x[1]) . '</dd>', $pay)) . '</dl>' : '') . '
      <p class="support-cta"><a class="btn btn-sm" href="/ge?org=' . $key . '#ge">' . t($lang, 'give_now') . '</a> <a class="btn btn-sm btn-ghost" href="/annonser?org=' . $key . '#bestall">' . t($lang, 'advertise_cta') . '</a></p>
      <h3>' . t($lang, 'contact') . '</h3>
      <p>' . esc($o['address']) . ($o['email'] ? '<br><a href="mailto:' . esc($o['email']) . '">' . esc($o['email']) . '</a>' : '') . ($o['phone'] ? '<br>' . esc($o['phone']) : '') . ($o['orgNumber'] ? '<br>' . t($lang, 'org_nr') . ' ' . esc($o['orgNumber']) : '') . '</p>
      ' . social_links($o, $lang) . '
    </aside>
  </div>
  <section class="wrap"><h2>' . t($lang, 'news_from') . ' ' . esc($o['name']) . '</h2>' . post_cards($lang, published_posts($key)) . '</section>
  <section class="wrap"><h2>' . t($lang, 'images') . '</h2>' . gallery_items($lang, array_values(array_filter(DB::$d['gallery'], fn($g) => $g['org'] === $key))) . '</section>';
    return layout($ctx, ['title' => $o['name'], 'active' => $key, 'body' => $body, 'meta' => ['url' => ORG_PATH[$key]]]);
}

// Ge en gåva: välj organisation och belopp, få en Swish-kod.
// Swish-länken öppnar appen med nummer, belopp och meddelande ifyllt (för den som besöker sidan med mobilen).
function swish_link(string $num, int $amount, string $msg): string
{
    return 'swish://payment?data=' . rawurlencode(json_encode(['version' => 1, 'payee' => ['value' => swish_digits($num)], 'amount' => ['value' => $amount], 'message' => ['value' => $msg, 'editable' => true]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
const GIFT_AMOUNTS = [100, 250, 500, 1000];
function view_gava(array $ctx, ?string $org, ?int $amount, ?string $qr): string
{
    $lang = $ctx['lang'];
    $o = $org ? orgs()[$org] : null;
    $result = '';
    if ($o && $amount) {
        $result = '
    <div class="gift-result" id="swish">
      ' . ($o['swish'] ? '
      <div class="swish-box">
        ' . ($qr ? '<img src="' . $qr . '" alt="Swish QR" width="200" height="200">' : '') . '
        <div>
          <h2>' . t($lang, 'gift_thanks') . '</h2>
          <p>' . t($lang, 'gift_scan') . '</p>
          <p class="swish-rows">' . t($lang, 'number') . ': <strong>' . esc($o['swish']) . '</strong> (' . esc($o['name']) . ')<br>' . t($lang, 'amount') . ': <strong>' . kr($amount, $lang) . '</strong><br>' . t($lang, 'message') . ': <strong>' . t($lang, 'gift_msg') . '</strong></p>
          <a class="btn swish-app" href="' . esc(swish_link($o['swish'], $amount, t($lang, 'gift_msg'))) . '">' . t($lang, 'open_swish') . '</a>
          ' . ($o['bankgiro'] ? '<p class="muted">' . t($lang, 'gift_bg') . ' ' . esc($o['bankgiro']) . '.</p>' : '') . '
        </div>
      </div>' : '<p class="notice">' . t($lang, 'gift_no_swish') . ' ' . ($o['email'] ? '<a href="mailto:' . esc($o['email']) . '">' . esc($o['email']) . '</a>' : '') . ($o['bankgiro'] ? '<br>' . t($lang, 'gift_bg') . ' ' . esc($o['bankgiro']) . '.' : '') . '</p>') . '
    </div>';
    }
    $card = function (string $k) use ($lang, $org, $amount) {
        $x = orgs()[$k]; $on = $org === $k;
        $amt = $on && $amount ? $amount : 250;
        $preset = in_array($amt, GIFT_AMOUNTS, true);
        $amts = implode('', array_map(fn($a) => '<label class="amount"><input type="radio" name="belopp" value="' . $a . '"' . ($preset && $a === $amt ? ' checked' : '') . '><span>' . kr($a, $lang) . '</span></label>', GIFT_AMOUNTS));
        return '<form class="gift-card' . ($on ? ' is-selected' : '') . '" method="get" action="/ge#swish">
      <input type="hidden" name="org" value="' . $k . '">
      <div class="gift-org"><span class="gift-logo gift-logo-' . $k . '"><img src="' . ORG_LOGO[$k] . '" alt=""></span><h2>' . esc($x['name']) . '</h2></div>
      ' . goal_meter($lang, $k, false) . '
      <fieldset><legend>' . t($lang, 'gift_amount') . '</legend>
        <div class="amounts">' . $amts . '
          <label class="amount amount-other"><input type="radio" name="belopp" value="other"' . ($preset ? '' : ' checked') . '><span>' . t($lang, 'gift_other') . '</span></label></div>
        <label class="field other-field">' . t($lang, 'gift_other') . ' (kr)<input type="number" name="annat" min="1" max="1000000" step="1" inputmode="numeric" value="' . ($preset ? '' : $amt) . '"></label>
      </fieldset>
      <button class="btn" type="submit">' . t($lang, 'gift_show_qr') . '</button>
      ' . ($x['bankgiro'] ? '<p class="muted gift-bg">' . t($lang, 'bankgiro') . ': <strong>' . esc($x['bankgiro']) . '</strong></p>' : '') . '
    </form>';
    };
    $body = page_head($lang, 'gava', t($lang, 'give_gift')) . '
  <div class="wrap" id="ge">
    ' . $result . '
    <div class="gift-grid">' . $card('hosianna') . $card('nkc') . '</div>
  </div>';
    return layout($ctx, ['title' => t($lang, 'give_gift'), 'active' => 'gava', 'body' => $body, 'meta' => ['url' => '/ge']]);
}

function view_simple(array $ctx, string $title, string $html): string
{
    return layout($ctx, ['title' => $title, 'body' => '<div class="page-head"><div class="wrap narrow"><h1>' . esc($title) . '</h1>' . $html . '</div></div>']);
}
function view_not_found(array $ctx): string { return view_simple($ctx, t($ctx['lang'], 'not_found'), '<p><a href="/">' . t($ctx['lang'], 'to_start') . '</a></p>'); }
