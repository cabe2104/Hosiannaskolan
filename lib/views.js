// Server-renderade sidor på svenska eller engelska. Allt innehåll escapas;
// admintexter får enkel formatering.
const db = require('./db');
const { DEMO, DEMO_USER, DEMO_PASS } = require('./demo');
const { t, L, fmtDate } = require('./i18n');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

// Versionsnummer på CSS och JS, så att webbläsare alltid hämtar den senaste designen
// i stället för en gammal sparad kopia.
const ASSET_V = crypto.createHash('sha1')
  .update(['css/style.css', 'js/site.js'].map((f) => fs.readFileSync(path.join(__dirname, '..', 'public', f))).join(''))
  .digest('hex').slice(0, 10);

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// Fritext -> HTML: stycken, radbrytningar, **fet**, länkar.
function richText(s) {
  return String(s ?? '').trim().split(/\n{2,}/).filter(Boolean).map((p) => {
    const h = esc(p).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" rel="noopener" target="_blank">$1</a>')
      .replace(/\n/g, '<br>');
    return `<p>${h}</p>`;
  }).join('');
}
const plain = (s, n = 160) => { const x = String(s ?? '').replace(/\*\*/g, '').replace(/\s+/g, ' ').trim(); return x.length > n ? x.slice(0, n - 1) + '…' : x; };
const kr = (n, lang = 'sv') => Number(n).toLocaleString(lang === 'en' ? 'en-GB' : 'sv-SE') + (lang === 'en' ? ' SEK' : ' kr');
const today = () => new Date().toISOString().slice(0, 10);
const ext = (u) => (u && !/^https?:\/\//.test(u) ? 'https://' + u : u);
const orgs = () => db.data.settings.orgs;
const ORG_PATH = { hosianna: '/hosiannaskolan', nkc: '/nkc' };
const ORG_LOGO = { hosianna: '/img/hosianna-mark.png', nkc: '/img/nkc-logo.png' };

const NAV = [
  ['/', 'nav_diary', 'home'],
  ['/annonser', 'nav_ads', 'annonser'],
  ['/galleri', 'nav_gallery', 'galleri'],
  ['/hosiannaskolan', 'nav_hosianna', 'hosianna'],
  ['/nkc', 'nav_nkc', 'nkc'],
  ['/ge', 'nav_give', 'gava'],
];

function langUrl(path, lang) {
  const u = new URL(path || '/', 'http://x');
  u.searchParams.set('lang', lang);
  return u.pathname + u.search;
}

function layout(ctx, { title, active, body, meta = {} }) {
  const { lang } = ctx;
  const s = db.data.settings;
  const site = L(lang, s, 'siteName');
  const fullTitle = title ? `${title} – ${site}` : `${site} – ${L(lang, s, 'tagline')}`;
  const base = s.baseUrl.replace(/\/$/, '');
  const ogImg = meta.image ? (meta.image.startsWith('http') ? meta.image : base + meta.image) : base + '/img/og-default.png';
  const other = lang === 'en' ? 'sv' : 'en';
  const O = orgs();
  return `<!DOCTYPE html>
<html lang="${lang}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(fullTitle)}</title>
<meta name="description" content="${esc(meta.description || L(lang, s, 'tagline'))}">
<meta property="og:type" content="${meta.type || 'website'}">
<meta property="og:title" content="${esc(meta.ogTitle || fullTitle)}">
<meta property="og:description" content="${esc(meta.description || L(lang, s, 'tagline'))}">
<meta property="og:image" content="${esc(ogImg)}">
<meta property="og:locale" content="${lang === 'en' ? 'en_GB' : 'sv_SE'}">
${meta.url ? `<meta property="og:url" content="${esc(base + meta.url)}">` : ''}
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/img/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/style.css?v=${ASSET_V}">
</head>
<body class="page-${esc(active || '')}">
${DEMO ? `<div class="demo-banner">${esc(t(lang, 'demo_banner'))} <code>${DEMO_USER}</code>, ${t(lang, 'password')} <code>${DEMO_PASS}</code>.</div>` : ''}
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/"><img src="/img/hosianna-mark.png" alt="Hosiannaskolan"><span class="brand-nkc"><img src="/img/nkc-logo.png" alt="NKC"></span><span class="brand-name">${esc(site)}</span></a>
    <div class="header-right">
      <a class="lang" href="${esc(langUrl(ctx.path, other))}" hreflang="${other}" lang="${other}" title="${esc(t(lang, 'lang_switch'))}">${t(lang, 'lang_code')}</a>
      <button class="nav-toggle" aria-expanded="false" aria-controls="nav">${t(lang, 'menu')}</button>
    </div>
  </div>
  <nav id="nav" class="tabs-nav"><div class="wrap">
    ${NAV.map(([href, key, k]) => `<a href="${href}"${k === active ? ' aria-current="page"' : ''} class="tab-${k}">${t(lang, key)}</a>`).join('')}
  </div></nav>
</header>
<main>${body}</main>
<footer class="site-footer">
  <div class="wrap footer-inner">
    ${['hosianna', 'nkc'].map((k) => {
      const o = O[k];
      return `<div class="footer-org">
        <a href="${ORG_PATH[k]}" class="footer-logo footer-logo-${k}"><img src="${k === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png'}" alt="${esc(o.name)}"></a>
        <p>${esc(o.address)}${o.email ? `<br><a href="mailto:${esc(o.email)}">${esc(o.email)}</a>` : ''}${o.phone ? `<br>${esc(o.phone)}` : ''}</p>
        ${o.swish ? `<p>${t(lang, 'swish')}: <strong>${esc(o.swish)}</strong>${o.bankgiro ? `<br>${t(lang, 'bankgiro')}: <strong>${esc(o.bankgiro)}</strong>` : ''}</p>` : o.bankgiro ? `<p>${t(lang, 'bankgiro')}: <strong>${esc(o.bankgiro)}</strong></p>` : ''}
        ${socialLinks(o, lang)}
      </div>`;
    }).join('')}
  </div>
  <div class="wrap footer-bottom"><span>© ${new Date().getFullYear()} ${esc(site)}</span><span><a href="${esc(langUrl(ctx.path, other))}">${t(lang, 'lang_switch')}</a> · <a href="/admin">Admin</a></span></div>
</footer>
<script>window.I18N=${JSON.stringify({ link_copied: t(lang, 'link_copied'), ig_copied_share: t(lang, 'ig_copied_share'), ig_downloaded: t(lang, 'ig_downloaded'), ig_noimage: t(lang, 'ig_noimage'), pause: t(lang, 'pause'), play: t(lang, 'play') }).replace(/</g, '\\u003c')}</script>
<script src="/js/site.js?v=${ASSET_V}" defer></script>
</body></html>`;
}

// Ikoner för webbplats, Facebook och Instagram (enfärgade, ärver textfärgen).
const ICONS = {
  website: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9s-1.3 6.4-3.9 9c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.6 12 3z"/></svg>',
  facebook: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.8v3h2.6V21h3.1z"/></svg>',
  instagram: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r="1" fill="currentColor" stroke="none"/></svg>',
};
function socialLinks(o, lang) {
  const links = [['website', o.website, t(lang, 'website')], ['facebook', o.facebook, 'Facebook'], ['instagram', o.instagram, 'Instagram']].filter(([, u]) => u);
  if (!links.length) return '';
  return `<p class="social">${links.map(([k, u, l]) => `<a class="social-icon social-${k}" href="${esc(ext(u))}" target="_blank" rel="noopener" aria-label="${esc(`${l} – ${o.name}`)}" title="${esc(l)}">${ICONS[k]}</a>`).join('')}</p>`;
}

const pageSections = (page) => db.data.sections.filter((x) => x.page === page).sort((a, b) => a.order - b.order);
function sections(lang, page, { skipFirst = false } = {}) {
  let list = pageSections(page);
  if (skipFirst) list = list.slice(1);
  return list.map((x) => `
    <section class="text-section${x.image ? ' has-image' : ''}">
      ${x.image ? `<img src="${esc(x.image)}" alt="" class="section-img">` : ''}
      <div>${L(lang, x, 'heading') ? `<h2>${esc(L(lang, x, 'heading'))}</h2>` : ''}<div class="prose">${richText(L(lang, x, 'body'))}</div></div>
    </section>`).join('');
}
function pageHead(lang, page, fallback) {
  const f = pageSections(page)[0];
  return `<div class="page-head"><div class="wrap narrow"><h1>${esc(L(lang, f, 'heading') || fallback)}</h1>${f ? `<div class="lead prose">${richText(L(lang, f, 'body'))}</div>` : ''}</div></div>`;
}

function activeAds() {
  const d = today();
  return db.data.ads.filter((a) => a.status === 'aktiv' && a.startDate <= d && a.endDate > d)
    .sort((a, b) => (b.price - a.price) || a.company.localeCompare(b.company, 'sv'));
}
const adHref = (a) => (a.website ? ext(a.website) : '');

function adSlideshow(lang) {
  const ads = activeAds();
  const pkgs = db.data.packages.filter((p) => p.active);
  const minPrice = pkgs.length ? Math.min(...pkgs.map((p) => p.price)) : null;
  const slides = ads.map((a) => {
    const href = adHref(a), o = orgs()[a.org] || orgs().hosianna;
    return `<li class="slide">
      <div class="slide-logo">${a.logo ? `<img src="${esc(a.logo)}" alt="${esc(a.company)}">` : `<span class="slide-name">${esc(a.company)}</span>`}</div>
      <div class="slide-info">
        <strong>${esc(a.company)}</strong>
        ${a.adText ? `<span>${esc(a.adText)}</span>` : ''}
        <span class="slide-org">${t(lang, 'supports')} ${esc(o.name)}</span>
        ${href ? `<a href="${esc(href)}" target="_blank" rel="noopener sponsored">${t(lang, 'visit_site')} →</a>` : ''}
      </div>
    </li>`;
  });
  slides.push(`<li class="slide slide-cta">
      <div class="slide-info"><strong>${t(lang, 'your_ad_here')}</strong><span>${t(lang, 'your_ad_here_text')}</span>
      <a class="btn btn-sm" href="/annonser">${t(lang, 'advertise_cta')}${minPrice ? ` – ${t(lang, 'from')} ${kr(minPrice, lang)}` : ''}</a></div>
    </li>`);
  return `<section class="slideshow" data-carousel aria-roledescription="carousel" aria-label="${esc(t(lang, 'sponsors'))}" data-interval="${Number(db.data.settings.slideSeconds) || 5}">
    <div class="slideshow-head"><h2>${t(lang, 'sponsors')}</h2><a href="/annonser">${t(lang, 'become_sponsor')}</a></div>
    <div class="slideshow-frame carousel-frame">
      <ul class="slides">${slides.join('')}</ul>
      ${carouselControls(lang, slides.length)}
    </div>
  </section>`;
}

function carouselControls(lang, n) {
  if (n < 2) return '';
  return `<div class="slide-controls">
    <button type="button" class="slide-prev" aria-label="${esc(t(lang, 'prev'))}">‹</button>
    <div class="slide-dots">${Array.from({ length: n }, (_, i) => `<button type="button" aria-label="${i + 1}"${i === 0 ? ' aria-current="true"' : ''}></button>`).join('')}</div>
    <button type="button" class="slide-next" aria-label="${esc(t(lang, 'next'))}">›</button>
    <button type="button" class="slide-pause" aria-label="${esc(t(lang, 'pause'))}">❚❚</button>
  </div>`;
}

// Bildspel med bilder från branden överst på startsidan (redigeras i admin under "Bildspel").
// Bara rubriken ligger ovanpå bilderna. Bildtexten för aktuell bild visas i en list direkt under.
function heroShow(lang, f) {
  const slides = [...(db.data.heroSlides || [])].sort((a, b) => a.order - b.order);
  const text = `<div class="hero-text wrap"><h1>${esc(L(lang, f, 'heading') || t(lang, 'nav_diary'))}</h1></div>`;
  if (!slides.length) return `<section class="hero-show hero-empty">${text}</section>`;
  return `<section class="hero-show" data-carousel aria-roledescription="carousel" aria-label="${esc(t(lang, 'fire_images'))}" data-interval="6">
    <div class="carousel-frame">
      <ul class="slides">${slides.map((s, i) => `<li class="slide hero-slide"><img src="${esc(s.image)}" alt="${esc(L(lang, s, 'caption'))}" ${i ? 'loading="lazy"' : 'fetchpriority="high"'}></li>`).join('')}</ul>
      ${text}
    </div>
    <div class="hero-bar"><div class="wrap hero-bar-inner">
      <ul class="hero-captions" aria-live="polite">${slides.map((s, i) => `<li class="carousel-caption${i ? '' : ' on'}">${esc(L(lang, s, 'caption'))}</li>`).join('')}</ul>
      ${carouselControls(lang, slides.length)}
    </div></div>
  </section>`;
}

// Texten och knapparna direkt under bildspelet.
function heroIntro(lang, f) {
  const first = String(L(lang, f, 'body') || '').split(/\n{2,}/)[0];
  return `<section class="wrap narrow hero-intro">
    ${first ? `<div class="prose lead">${richText(first)}</div>` : ''}
    <div class="hero-cta">
      <a class="btn" href="/ge">${t(lang, 'give_now')}</a>
      <a class="btn btn-ghost" href="/annonser">${t(lang, 'advertise_cta')}</a>
    </div>
  </section>`;
}

// Bild- eller videoplatserna på startsidan (redigeras i admin under "Bildspel").
const ytId = (u) => (String(u || '').match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([\w-]{11})/) || [])[1];
function mediaBlock(lang, slot) {
  const m = db.data.homeMedia?.[slot];
  if (!m || !m.src) return '';
  const cap = L(lang, m, 'caption');
  let inner = '';
  if (m.type === 'youtube' && ytId(m.src)) inner = `<div class="media-embed"><iframe src="https://www.youtube-nocookie.com/embed/${ytId(m.src)}?rel=0" title="${esc(cap || 'Video')}" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>`;
  else if (m.type === 'video') inner = `<video src="${esc(m.src)}" playsinline preload="metadata" ${m.autoplay ? 'autoplay muted loop' : 'controls'}></video>`;
  else inner = `<img src="${esc(m.src)}" alt="${esc(cap)}" loading="lazy">`;
  return `<figure class="wrap media-block media-${slot}">${inner}${cap ? `<figcaption>${esc(cap)}</figcaption>` : ''}</figure>`;
}

function sponsorGrid(lang) {
  const ads = activeAds();
  if (!ads.length) return '';
  return `<h2>${t(lang, 'sponsors')}</h2><ul class="sponsor-grid">${ads.map((a) => {
    const href = adHref(a);
    const inner = a.logo ? `<img src="${esc(a.logo)}" alt="${esc(a.company)}">` : `<span class="sponsor-name">${esc(a.company)}</span>`;
    return `<li class="sponsor">${href ? `<a href="${esc(href)}" target="_blank" rel="noopener sponsored">` : '<div>'}${inner}${a.adText ? `<span class="sponsor-text">${esc(a.adText)}</span>` : ''}${href ? '</a>' : '</div>'}</li>`;
  }).join('')}</ul>`;
}

const orgTag = (org) => `<span class="tag tag-${org}">${org === 'nkc' ? 'NKC' : 'Hosiannaskolan'}</span>`;

function postCards(lang, posts) {
  if (!posts.length) return `<p class="muted">${t(lang, 'no_posts')}</p>`;
  return `<div class="post-grid">${posts.map((p) => `
    <article class="post-card">
      <a href="/dagbok/${p.id}">
        ${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : `<div class="post-card-ph ph-${p.org}"><img src="${ORG_LOGO[p.org] || ORG_LOGO.hosianna}" alt=""></div>`}
        <div class="post-card-body">
          <div class="post-meta"><time datetime="${esc(p.date)}">${fmtDate(lang, p.date)}</time>${orgTag(p.org)}</div>
          <h3>${esc(L(lang, p, 'title'))}</h3>
          <p>${esc(plain(L(lang, p, 'body'), 140))}</p>
        </div>
      </a>
    </article>`).join('')}</div>`;
}

function galleryItems(lang, items) {
  if (!items.length) return `<p class="muted">${t(lang, 'no_images')}</p>`;
  return `<div class="gallery">${items.map((g) => {
    const both = g.before && g.after;
    const title = L(lang, g, 'title'), cap = L(lang, g, 'caption');
    const media = both
      ? `<div class="compare" style="--pos:50%"><img src="${esc(g.after)}" alt="${t(lang, 'after')}" class="compare-after"><div class="compare-before-wrap"><img src="${esc(g.before)}" alt="${t(lang, 'before')}"></div><span class="lbl lbl-before">${t(lang, 'before')}</span><span class="lbl lbl-after">${t(lang, 'after')}</span><input type="range" min="0" max="100" value="50" aria-label="${esc(t(lang, 'compare'))}"></div>`
      : `<div class="single"><img src="${esc(g.before || g.after)}" alt="${esc(title)}" loading="lazy"><span class="lbl lbl-before">${t(lang, g.before ? 'before' : 'after')}</span></div>`;
    return `<figure class="gallery-item">${media}<figcaption><span class="post-meta">${orgTag(g.org)}</span><strong>${esc(title)}</strong>${cap ? `<span>${esc(cap)}</span>` : ''}</figcaption></figure>`;
  }).join('')}</div>`;
}

function orgFilter(lang, base, current) {
  const opts = [['', t(lang, 'all')], ['hosianna', 'Hosiannaskolan'], ['nkc', 'Nordanstigs Kristna Center']];
  return `<nav class="chips" aria-label="Filter">${opts.map(([v, l]) => `<a href="${base}${v ? `?org=${v}` : ''}"${(current || '') === v ? ' aria-current="true"' : ''}>${esc(l)}</a>`).join('')}</nav>`;
}

const publishedPosts = (org) => db.data.posts.filter((p) => p.published && (!org || p.org === org)).sort((a, b) => b.date.localeCompare(a.date));

// ---------- Sidor ----------
// Insamlingsmätare: visas bara när admin har angett ett mål.
function goalMeter(lang, key, { link = true } = {}) {
  const o = orgs()[key];
  const goal = Number(o.goal) || 0, raised = Math.max(0, Number(o.raised) || 0);
  if (!goal) return '';
  const pct = Math.min(100, Math.round((raised / goal) * 100));
  return `<div class="meter meter-${key}">
    <div class="meter-top"><strong>${esc(o.name)}</strong><span>${pct} %</span></div>
    <div class="meter-bar" role="progressbar" aria-valuemin="0" aria-valuemax="${goal}" aria-valuenow="${raised}" aria-label="${esc(`${t(lang, 'fundraising')} ${o.name}`)}"><span style="width:${pct}%"></span></div>
    <div class="meter-sub"><span>${esc(t(lang, 'raised_of', { r: kr(raised, lang), g: kr(goal, lang) }))}</span>${o.raisedDate ? `<span class="muted">${esc(t(lang, 'raised_updated', { d: fmtDate(lang, o.raisedDate) }))}</span>` : ''}</div>
    ${link ? `<a class="btn btn-sm" href="/ge?org=${key}#ge">${t(lang, 'give_now')}</a>` : ''}
  </div>`;
}
function goalMeters(lang) {
  const m = ['hosianna', 'nkc'].map((k) => goalMeter(lang, k)).filter(Boolean);
  return m.length ? `<section class="wrap meters"><h2>${t(lang, 'fundraising')}</h2><div class="meter-grid">${m.join('')}</div></section>` : '';
}
// De tre rutorna under bildspelet: Vad hände? Vad behövs? Så kan du hjälpa.
function infoBoxes(lang) {
  const list = pageSections('info');
  if (!list.length) return '';
  return `<section class="wrap info-boxes">${list.map((x, i) => `<div class="info-box">
      <span class="info-num">${i + 1}</span>
      ${L(lang, x, 'heading') ? `<h2>${esc(L(lang, x, 'heading'))}</h2>` : ''}
      <div class="prose">${richText(L(lang, x, 'body'))}</div>
    </div>`).join('')}</section>`;
}

function home(ctx, org) {
  const { lang } = ctx;
  const f = pageSections('home')[0];
  const rest = String(L(lang, f, 'body') || '').split(/\n{2,}/).slice(1).join('\n\n');
  const body = `
  ${heroShow(lang, f)}
  ${heroIntro(lang, f)}
  ${mediaBlock(lang, 'a')}
  ${infoBoxes(lang)}
  ${goalMeters(lang)}
  ${mediaBlock(lang, 'b')}
  <div class="wrap">${adSlideshow(lang)}</div>
  <div class="wrap narrow">${sections(lang, 'home', { skipFirst: true })}</div>
  <section class="wrap feed">
    <div class="feed-head"><div><h2>${t(lang, 'diary_entries')}</h2>${rest ? `<div class="prose feed-lead">${richText(rest)}</div>` : ''}</div>${orgFilter(lang, '/', org)}</div>
    ${postCards(lang, publishedPosts(org))}
  </section>`;
  return layout(ctx, { active: 'home', body, meta: { url: '/' } });
}

function annonser(ctx, { renewAd, error, values = {} } = {}) {
  const { lang } = ctx;
  const s = db.data.settings, O = orgs();
  const pkgs = db.data.packages.filter((p) => p.active).sort((a, b) => a.months - b.months);
  const fromAd = renewAd ? Object.fromEntries(['company', 'contactName', 'email', 'phone', 'website', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'payment', 'packageId', 'org'].map((k) => [k, renewAd[k]])) : {};
  const v = { ...fromAd, ...values };
  const selPkg = v.packageId || pkgs[0]?.id;
  const selOrg = v.org || 'hosianna';
  const pay = v.payment || (O[selOrg].swish ? 'swish' : 'faktura');
  const body = `
  ${pageHead(lang, 'annonser', t(lang, 'nav_ads'))}
  <div class="wrap narrow">
    ${sections(lang, 'annonser', { skipFirst: true })}
    ${sponsorGrid(lang)}
    ${renewAd ? `<div class="notice">${esc(t(lang, 'renewing', { c: renewAd.company, d: fmtDate(lang, renewAd.endDate) }))}</div>` : ''}
    ${error ? `<div class="notice notice-error" role="alert">${esc(error)}</div>` : ''}
    <form class="order-form" id="bestall" method="post" action="/annonser" enctype="multipart/form-data">
      ${renewAd ? `<input type="hidden" name="renewToken" value="${esc(renewAd.renewToken)}">` : ''}
      <fieldset>
        <legend><span class="step">1</span> ${t(lang, 'step_org')}</legend>
        <div class="org-options">
          ${['hosianna', 'nkc'].map((k) => `
          <label class="org-option">
            <input type="radio" name="org" value="${k}" ${k === selOrg ? 'checked' : ''} data-swish="${esc(O[k].swish)}">
            <span class="org-card org-card-${k}"><img src="${ORG_LOGO[k]}" alt=""><strong>${esc(O[k].name)}</strong></span>
          </label>`).join('')}
        </div>
      </fieldset>
      <fieldset>
        <legend><span class="step">2</span> ${t(lang, 'step_period')}</legend>
        <div class="packages">
          ${pkgs.map((p) => `
          <label class="package">
            <input type="radio" name="packageId" value="${p.id}" ${p.id === selPkg ? 'checked' : ''} required data-price="${p.price}">
            <span class="package-card">
              <span class="package-name">${esc(L(lang, p, 'name'))}</span>
              <span class="package-price">${kr(p.price, lang)}</span>
              <span class="package-desc">${esc(L(lang, p, 'description'))}</span>
            </span>
          </label>`).join('')}
        </div>
        ${renewAd ? '' : `<label class="field field-sm">${t(lang, 'start_date')}<input type="date" name="startDate" value="${esc(v.startDate || today())}" min="${today()}"></label>`}
      </fieldset>
      <fieldset>
        <legend><span class="step">3</span> ${t(lang, 'step_ad')}</legend>
        <div class="grid-2">
          <label class="field">${t(lang, 'company')} *<input name="company" required maxlength="120" value="${esc(v.company)}" autocomplete="organization"></label>
          <label class="field">${t(lang, 'website')}<input name="website" maxlength="200" placeholder="www.foretaget.se" value="${esc(v.website)}" autocomplete="url"></label>
        </div>
        <label class="field">${t(lang, 'ad_text')}<input name="adText" maxlength="90" placeholder="${esc(t(lang, 'ad_text_ph'))}" value="${esc(v.adText)}"></label>
        <label class="field">${t(lang, 'logo')}${renewAd?.logo ? t(lang, 'logo_keep') : ''}<input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml"></label>
      </fieldset>
      <fieldset>
        <legend><span class="step">4</span> ${t(lang, 'step_contact')}</legend>
        <div class="grid-2">
          <label class="field">${t(lang, 'name')} *<input name="contactName" required maxlength="120" value="${esc(v.contactName)}" autocomplete="name"></label>
          <label class="field">${t(lang, 'phone')}<input name="phone" type="tel" maxlength="40" value="${esc(v.phone)}" autocomplete="tel"></label>
        </div>
        <label class="field">${t(lang, 'email')} *<input name="email" type="email" required maxlength="160" value="${esc(v.email)}" autocomplete="email"><small>${t(lang, 'email_help')}</small></label>
      </fieldset>
      <fieldset>
        <legend><span class="step">5</span> ${t(lang, 'step_payment')}</legend>
        <div class="pay-options">
          <label class="pay pay-swish"><input type="radio" name="payment" value="swish" ${pay === 'swish' ? 'checked' : ''}><span><strong>Swish</strong><small class="swish-to" data-to="${esc(t(lang, 'pay_swish_to'))}" data-missing="${esc(t(lang, 'swish_missing'))}"></small></span></label>
          <label class="pay"><input type="radio" name="payment" value="faktura" ${pay === 'faktura' ? 'checked' : ''}><span><strong>${t(lang, 'invoice')}</strong><small>${esc(t(lang, 'invoice_terms', { d: s.invoiceDueDays }))}</small></span></label>
        </div>
        <div class="invoice-fields" ${pay === 'faktura' ? '' : 'hidden'}>
          <div class="grid-2">
            <label class="field">${t(lang, 'org_number_req')} *<input name="orgNumber" maxlength="20" placeholder="556677-8899" value="${esc(v.orgNumber)}"></label>
            <label class="field">${t(lang, 'your_ref')}<input name="invoiceRef" maxlength="80" value="${esc(v.invoiceRef)}"></label>
          </div>
          <label class="field">${t(lang, 'invoice_address')} *<textarea name="invoiceAddress" rows="3" maxlength="300">${esc(v.invoiceAddress)}</textarea></label>
        </div>
      </fieldset>
      <div class="order-summary">
        <div><span class="muted">${t(lang, 'to_pay')}</span><strong class="sum-price" data-cur="${lang === 'en' ? ' SEK' : ' kr'}" data-locale="${lang === 'en' ? 'en-GB' : 'sv-SE'}">–</strong></div>
        <button class="btn btn-lg" type="submit">${t(lang, 'send_order')}</button>
      </div>
      <p class="muted small">${t(lang, 'order_note')}</p>
    </form>
  </div>`;
  return layout(ctx, { title: t(lang, 'nav_ads'), active: 'annonser', body, meta: { url: '/annonser' } });
}

function tack(ctx, ad, qrDataUrl) {
  const { lang } = ctx;
  const s = db.data.settings, o = orgs()[ad.org] || orgs().hosianna;
  const pkg = db.data.packages.find((p) => p.id === ad.packageId);
  const body = `
  <div class="page-head"><div class="wrap narrow"><h1>${t(lang, 'thanks')}</h1><p class="lead">${esc(t(lang, 'order_received', { n: ad.orderNo, e: ad.email }))}</p></div></div>
  <div class="wrap narrow">
    <div class="receipt">
      <dl>
        <dt>${t(lang, 'company')}</dt><dd>${esc(ad.company)}</dd>
        <dt>${t(lang, 'supporting')}</dt><dd>${esc(o.name)}</dd>
        <dt>${t(lang, 'period')}</dt><dd>${esc(pkg ? L(lang, pkg, 'name') : ad.packageName)} · ${fmtDate(lang, ad.startDate)} – ${fmtDate(lang, ad.endDate)}</dd>
        <dt>${t(lang, 'amount')}</dt><dd>${kr(ad.price, lang)}</dd>
      </dl>
      ${ad.payment === 'swish' ? `
      <div class="swish-box">
        ${qrDataUrl ? `<img src="${qrDataUrl}" alt="Swish QR" width="200" height="200">` : ''}
        <div>
          <h2>${t(lang, 'pay_with_swish')}</h2>
          <p>${t(lang, 'scan_qr')}</p>
          <p class="swish-rows">${t(lang, 'number')}: <strong>${esc(o.swish)}</strong> (${esc(o.name)})<br>${t(lang, 'amount')}: <strong>${kr(ad.price, lang)}</strong><br>${t(lang, 'message')}: <strong>${t(lang, 'ad_word')} ${ad.orderNo}</strong></p>
        </div>
      </div>` : `
      <div class="swish-box"><div><h2>${t(lang, 'invoice')}</h2><p>${esc(t(lang, 'invoice_text', { c: ad.company, o: ad.orgNumber, d: s.invoiceDueDays }))}</p></div></div>`}
    </div>
    <p><a href="/">${t(lang, 'to_start')}</a></p>
  </div>`;
  return layout(ctx, { title: t(lang, 'thanks'), active: 'annonser', body });
}

function post(ctx, p) {
  const { lang } = ctx;
  const s = db.data.settings;
  const url = s.baseUrl.replace(/\/$/, '') + '/dagbok/' + p.id + (lang === 'en' ? '?lang=en' : '');
  const title = L(lang, p, 'title'), text = L(lang, p, 'body');
  const shareText = `${title}\n\n${plain(text, 600)}\n\n${url}`;
  const body = `
  <article class="post">
    <div class="wrap narrow">
      <p class="eyebrow"><a href="/">← ${t(lang, 'nav_diary')}</a></p>
      <div class="post-meta">${orgTag(p.org)}<time datetime="${esc(p.date)}">${fmtDate(lang, p.date)}</time></div>
      <h1>${esc(title)}</h1>
    </div>
    ${p.image ? `<div class="wrap post-hero"><img src="${esc(p.image)}" alt=""></div>` : ''}
    <div class="wrap narrow">
      <div class="prose">${richText(text)}</div>
      <div class="share" data-url="${esc(url)}" data-title="${esc(title)}" data-text="${esc(shareText)}" data-image="${esc(p.image || '')}">
        <span>${t(lang, 'share')}:</span>
        <a class="share-btn" href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}" target="_blank" rel="noopener">Facebook</a>
        <button class="share-btn js-native-share" hidden>${t(lang, 'share_more')}</button>
        <button class="share-btn js-instagram">Instagram</button>
        <button class="share-btn js-copy">${t(lang, 'copy_link')}</button>
      </div>
      <p class="share-hint" hidden></p>
    </div>
  </article>`;
  return layout(ctx, { title, active: 'home', body, meta: { type: 'article', ogTitle: title, description: plain(text, 200), image: p.image, url: '/dagbok/' + p.id } });
}

function galleri(ctx, org) {
  const { lang } = ctx;
  const items = db.data.gallery.filter((g) => !org || g.org === org).sort((a, b) => (b.date || '').localeCompare(a.date || ''));
  const body = `${pageHead(lang, 'galleri', t(lang, 'nav_gallery'))}<div class="wrap">${sections(lang, 'galleri', { skipFirst: true })}${orgFilter(lang, '/galleri', org)}${galleryItems(lang, items)}</div>`;
  return layout(ctx, { title: t(lang, 'nav_gallery'), active: 'galleri', body, meta: { url: '/galleri' } });
}

function orgPage(ctx, key) {
  const { lang } = ctx;
  const o = orgs()[key];
  const f = pageSections(key)[0];
  const pay = [o.swish && [t(lang, 'swish'), o.swish], o.bankgiro && [t(lang, 'bankgiro'), o.bankgiro]].filter(Boolean);
  const body = `
  <section class="org-hero org-hero-${key}">
    <div class="wrap org-hero-inner">
      <img src="${key === 'hosianna' ? '/img/hosianna-logo.png' : '/img/nkc-logo.png'}" alt="${esc(o.name)}" class="org-logo">
      <div><h1>${esc(L(lang, f, 'heading') || o.name)}</h1><div class="prose">${richText(L(lang, f, 'body'))}</div></div>
    </div>
  </section>
  <div class="wrap org-layout">
    <div class="org-main">${sections(lang, key, { skipFirst: true })}</div>
    <aside class="support-box">
      <h2>${t(lang, 'give_gift')}</h2>
      ${goalMeter(lang, key, { link: false })}
      ${pay.length ? `<dl>${pay.map(([l, v]) => `<dt>${l}</dt><dd>${esc(v)}</dd>`).join('')}</dl>` : ''}
      <p class="support-cta"><a class="btn btn-sm" href="/ge?org=${key}#ge">${t(lang, 'give_now')}</a> <a class="btn btn-sm btn-ghost" href="/annonser?org=${key}#bestall">${t(lang, 'advertise_cta')}</a></p>
      <h3>${t(lang, 'contact')}</h3>
      <p>${esc(o.address)}${o.email ? `<br><a href="mailto:${esc(o.email)}">${esc(o.email)}</a>` : ''}${o.phone ? `<br>${esc(o.phone)}` : ''}${o.orgNumber ? `<br>${t(lang, 'org_nr')} ${esc(o.orgNumber)}` : ''}</p>
      ${socialLinks(o, lang)}
    </aside>
  </div>
  <section class="wrap"><h2>${t(lang, 'news_from')} ${esc(o.name)}</h2>${postCards(lang, publishedPosts(key))}</section>
  <section class="wrap"><h2>${t(lang, 'images')}</h2>${galleryItems(lang, db.data.gallery.filter((g) => g.org === key))}</section>`;
  return layout(ctx, { title: o.name, active: key, body, meta: { url: ORG_PATH[key] } });
}

// Ge en gåva: välj organisation och belopp, få en Swish-kod.
// Öppnar Swish-appen med nummer, belopp och meddelande ifyllt (för den som besöker sidan med mobilen).
const swishLink = (num, amount, msg) => 'swish://payment?data=' + encodeURIComponent(JSON.stringify({ version: 1, payee: { value: String(num).replace(/\D/g, '') }, amount: { value: amount }, message: { value: msg, editable: true } }));
const GIFT_AMOUNTS = [100, 250, 500, 1000];
function gava(ctx, { org, amount, qr } = {}) {
  const { lang } = ctx;
  const sel = org && orgs()[org] ? org : null;
  const o = sel && orgs()[sel];
  const result = sel && amount ? `
    <div class="gift-result" id="swish">
      ${o.swish ? `
      <div class="swish-box">
        ${qr ? `<img src="${qr}" alt="Swish QR" width="200" height="200">` : ''}
        <div>
          <h2>${t(lang, 'gift_thanks')}</h2>
          <p>${t(lang, 'gift_scan')}</p>
          <p class="swish-rows">${t(lang, 'number')}: <strong>${esc(o.swish)}</strong> (${esc(o.name)})<br>${t(lang, 'amount')}: <strong>${kr(amount, lang)}</strong><br>${t(lang, 'message')}: <strong>${t(lang, 'gift_msg')}</strong></p>
          <a class="btn swish-app" href="${esc(swishLink(o.swish, amount, t(lang, 'gift_msg')))}">${t(lang, 'open_swish')}</a>
          ${o.bankgiro ? `<p class="muted">${t(lang, 'gift_bg')} ${esc(o.bankgiro)}.</p>` : ''}
        </div>
      </div>` : `<p class="notice">${t(lang, 'gift_no_swish')} ${o.email ? `<a href="mailto:${esc(o.email)}">${esc(o.email)}</a>` : ''}${o.bankgiro ? `<br>${t(lang, 'gift_bg')} ${esc(o.bankgiro)}.` : ''}</p>`}
    </div>` : '';
  const card = (k) => {
    const x = orgs()[k], on = sel === k;
    const amt = on && amount ? amount : 250;
    const preset = GIFT_AMOUNTS.includes(amt);
    return `<form class="gift-card${on ? ' is-selected' : ''}" method="get" action="/ge#swish">
      <input type="hidden" name="org" value="${k}">
      <div class="gift-org"><span class="gift-logo gift-logo-${k}"><img src="${ORG_LOGO[k]}" alt=""></span><h2>${esc(x.name)}</h2></div>
      ${goalMeter(lang, k, { link: false })}
      <fieldset><legend>${t(lang, 'gift_amount')}</legend>
        <div class="amounts">${GIFT_AMOUNTS.map((a) => `<label class="amount"><input type="radio" name="belopp" value="${a}"${preset && a === amt ? ' checked' : ''}><span>${kr(a, lang)}</span></label>`).join('')}
          <label class="amount amount-other"><input type="radio" name="belopp" value="other"${preset ? '' : ' checked'}><span>${t(lang, 'gift_other')}</span></label></div>
        <label class="field other-field">${t(lang, 'gift_other')} (kr)<input type="number" name="annat" min="1" max="1000000" step="1" inputmode="numeric" value="${preset ? '' : amt}"></label>
      </fieldset>
      <button class="btn" type="submit">${t(lang, 'gift_show_qr')}</button>
      ${x.bankgiro ? `<p class="muted gift-bg">${t(lang, 'bankgiro')}: <strong>${esc(x.bankgiro)}</strong></p>` : ''}
    </form>`;
  };
  const body = `
  ${pageHead(lang, 'gava', t(lang, 'give_gift'))}
  <div class="wrap" id="ge">
    ${result}
    <div class="gift-grid">${card('hosianna')}${card('nkc')}</div>
  </div>`;
  return layout(ctx, { title: t(lang, 'give_gift'), active: 'gava', body, meta: { url: '/ge' } });
}

function simple(ctx, title, html) {
  return layout(ctx, { title, body: `<div class="page-head"><div class="wrap narrow"><h1>${esc(title)}</h1>${html}</div></div>` });
}
const notFound = (ctx) => simple(ctx, t(ctx.lang, 'not_found'), `<p><a href="/">${t(ctx.lang, 'to_start')}</a></p>`);

module.exports = { ASSET_V, home, gava, annonser, tack, post, galleri, orgPage, notFound, simple, esc, kr, today, plain, fmtDate };
