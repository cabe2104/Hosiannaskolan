// Server-renderade sidor. Allt innehåll escapas; admintexter får enkel formatering.
const db = require('./db');
const { DEMO, DEMO_USER, DEMO_PASS } = require('./demo');

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// Fritext -> HTML: stycken, radbrytningar, **fet**, länkar.
function richText(s) {
  return String(s ?? '').trim().split(/\n{2,}/).map((p) => {
    let h = esc(p).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" rel="noopener" target="_blank">$1</a>')
      .replace(/\n/g, '<br>');
    return `<p>${h}</p>`;
  }).join('');
}
const plain = (s, n = 160) => { const t = String(s ?? '').replace(/\*\*/g, '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n - 1) + '…' : t; };

const MONTHS = ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'];
const fmtDate = (d) => { if (!d) return ''; const x = new Date(d); return `${x.getDate()} ${MONTHS[x.getMonth()]} ${x.getFullYear()}`; };
const kr = (n) => Number(n).toLocaleString('sv-SE') + ' kr';
const today = () => new Date().toISOString().slice(0, 10);

const NAV = [
  ['/', 'Start', 'home'],
  ['/annonsera', 'Annonsera', 'annonsera'],
  ['/dagbok', 'Dagbok', 'dagbok'],
  ['/galleri', 'Galleri', 'galleri'],
  ['/nkc', 'Nordanstigs Kristna Center', 'nkc'],
];

function layout({ title, active, body, meta = {} }) {
  const s = db.data.settings;
  const fullTitle = title ? `${title} – ${s.siteName}` : `${s.siteName} – ${s.tagline}`;
  const base = s.baseUrl.replace(/\/$/, '');
  const ogImg = meta.image ? (meta.image.startsWith('http') ? meta.image : base + meta.image) : base + '/img/og-default.png';
  return `<!DOCTYPE html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(fullTitle)}</title>
<meta name="description" content="${esc(meta.description || s.tagline)}">
<meta property="og:type" content="${meta.type || 'website'}">
<meta property="og:title" content="${esc(meta.ogTitle || fullTitle)}">
<meta property="og:description" content="${esc(meta.description || s.tagline)}">
<meta property="og:image" content="${esc(ogImg)}">
${meta.url ? `<meta property="og:url" content="${esc(base + meta.url)}">` : ''}
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="/img/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/css/style.css">
</head>
<body class="page-${esc(active || '')}">
${DEMO ? `<div class="demo-banner"><strong>Testversion.</strong> Inga betalningar görs och inga mejl skickas. Prova adminpanelen på <a href="/admin">/admin</a> – användare <code>${DEMO_USER}</code>, lösenord <code>${DEMO_PASS}</code>.</div>` : ''}
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/"><img src="/img/hosianna-mark.png" alt=""><span>${esc(s.siteName)}</span></a>
    <button class="nav-toggle" aria-expanded="false" aria-controls="nav">Meny</button>
    <nav id="nav" class="nav">
      ${NAV.map(([href, label, key]) => `<a href="${href}"${key === active ? ' aria-current="page"' : ''}${key === 'nkc' ? ' class="nav-nkc"' : ''}>${label}</a>`).join('')}
    </nav>
  </div>
</header>
<main>${body}</main>
<footer class="site-footer">
  <div class="wrap footer-inner">
    <div>
      <img src="/img/hosianna-logo.png" alt="Hosiannaskolan" class="footer-logo">
    </div>
    <div>
      <h3>Kontakt</h3>
      <p>${esc(s.postalAddress)}${s.contactEmail ? `<br><a href="mailto:${esc(s.contactEmail)}">${esc(s.contactEmail)}</a>` : ''}${s.contactPhone ? `<br>${esc(s.contactPhone)}` : ''}</p>
      ${s.orgNumber ? `<p class="muted">Org.nr ${esc(s.orgNumber)}</p>` : ''}
    </div>
    <div>
      <h3>Stöd oss</h3>
      <p>Swish: <strong>${esc(s.swishNumber)}</strong><br><a href="/annonsera">Köp en annonsplats</a></p>
      <p>${s.facebookUrl ? `<a href="${esc(s.facebookUrl)}" target="_blank" rel="noopener">Facebook</a>` : ''} ${s.instagramUrl ? ` · <a href="${esc(s.instagramUrl)}" target="_blank" rel="noopener">Instagram</a>` : ''}</p>
    </div>
  </div>
  <div class="wrap footer-bottom"><span>© ${new Date().getFullYear()} ${esc(s.siteName)}</span><a href="/admin">Admin</a></div>
</footer>
<script src="/js/site.js" defer></script>
</body></html>`;
}

function sections(page, { skipFirst = false } = {}) {
  let list = db.data.sections.filter((x) => x.page === page).sort((a, b) => a.order - b.order);
  if (skipFirst) list = list.slice(1);
  return list.map((x) => `
    <section class="text-section${x.image ? ' has-image' : ''}">
      ${x.image ? `<img src="${esc(x.image)}" alt="" class="section-img">` : ''}
      <div>${x.heading ? `<h2>${esc(x.heading)}</h2>` : ''}<div class="prose">${richText(x.body)}</div></div>
    </section>`).join('');
}
const firstSection = (page) => db.data.sections.filter((x) => x.page === page).sort((a, b) => a.order - b.order)[0];

function pageHead(page, fallbackTitle) {
  const f = firstSection(page);
  return `<div class="page-head"><div class="wrap narrow"><h1>${esc(f?.heading || fallbackTitle)}</h1>${f?.body ? `<div class="lead prose">${richText(f.body)}</div>` : ''}</div></div>`;
}

function activeAds() {
  const t = today();
  return db.data.ads.filter((a) => a.status === 'aktiv' && a.startDate <= t && a.endDate > t)
    .sort((a, b) => (b.price - a.price) || a.company.localeCompare(b.company, 'sv'));
}

function sponsorGrid(ads) {
  if (!ads.length) return `<div class="empty-sponsors"><p>Här visas företagen som stödjer återuppbyggnaden. Bli först!</p><a class="btn" href="/annonsera">Annonsera här</a></div>`;
  return `<ul class="sponsor-grid">${ads.map((a) => {
    const inner = a.logo ? `<img src="${esc(a.logo)}" alt="${esc(a.company)}">` : `<span class="sponsor-name">${esc(a.company)}</span>`;
    const href = a.website ? (/^https?:\/\//.test(a.website) ? a.website : 'https://' + a.website) : '';
    return `<li class="sponsor${a.price >= 1000 ? ' sponsor-lg' : ''}">${href ? `<a href="${esc(href)}" target="_blank" rel="noopener sponsored">` : '<div>'}${inner}${a.adText ? `<span class="sponsor-text">${esc(a.adText)}</span>` : ''}${href ? '</a>' : '</div>'}</li>`;
  }).join('')}</ul>`;
}

function postCards(posts) {
  if (!posts.length) return '<p class="muted">Inga inlägg ännu.</p>';
  return `<div class="post-grid">${posts.map((p) => `
    <article class="post-card">
      <a href="/dagbok/${p.id}">
        ${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<div class="post-card-ph"><img src="/img/hosianna-mark.png" alt=""></div>'}
        <div class="post-card-body">
          <time datetime="${esc(p.date)}">${fmtDate(p.date)}</time>${p.org === 'nkc' ? ' <span class="tag">NKC</span>' : ''}
          <h3>${esc(p.title)}</h3>
          <p>${esc(plain(p.body, 140))}</p>
        </div>
      </a>
    </article>`).join('')}</div>`;
}

function galleryItems(items) {
  if (!items.length) return '<p class="muted">Inga bilder ännu.</p>';
  return `<div class="gallery">${items.map((g) => {
    const both = g.before && g.after;
    const media = both
      ? `<div class="compare" style="--pos:50%"><img src="${esc(g.after)}" alt="Efter" class="compare-after"><div class="compare-before-wrap"><img src="${esc(g.before)}" alt="Före"></div><span class="lbl lbl-before">Före</span><span class="lbl lbl-after">Efter</span><input type="range" min="0" max="100" value="50" aria-label="Jämför före och efter"></div>`
      : `<div class="single"><img src="${esc(g.before || g.after)}" alt="${esc(g.title)}" loading="lazy"><span class="lbl lbl-before">${g.before ? 'Före' : 'Efter'}</span></div>`;
    return `<figure class="gallery-item">${media}<figcaption><strong>${esc(g.title)}</strong>${g.org === 'nkc' ? ' <span class="tag">NKC</span>' : ''}${g.caption ? `<span>${esc(g.caption)}</span>` : ''}</figcaption></figure>`;
  }).join('')}</div>`;
}

const publishedPosts = (org) => db.data.posts.filter((p) => p.published && (!org || p.org === org)).sort((a, b) => b.date.localeCompare(a.date));

// ---------- Sidor ----------
function home() {
  const s = db.data.settings;
  const f = firstSection('home');
  const pkgs = db.data.packages.filter((p) => p.active).sort((a, b) => a.months - b.months);
  const minPrice = pkgs.length ? Math.min(...pkgs.map((p) => p.price)) : null;
  const body = `
  <section class="hero">
    <div class="wrap hero-inner">
      <img src="/img/hosianna-logo.png" alt="Hosiannaskolan" class="hero-logo">
      <div class="hero-text">
        <p class="eyebrow">Gnarp · Återuppbyggnad</p>
        <h1>${esc(f?.heading || s.tagline)}</h1>
        <div class="prose">${richText(f?.body || '')}</div>
        <div class="hero-cta">
          <a class="btn" href="/annonsera">Köp en annonsplats${minPrice ? ` – från ${kr(minPrice)}` : ''}</a>
          <a class="btn btn-ghost" href="/dagbok">Följ dagboken</a>
        </div>
      </div>
    </div>
  </section>
  <div class="wrap narrow">${sections('home', { skipFirst: true })}</div>
  <section class="band">
    <div class="wrap">
      <div class="band-head"><h2>Företag som stödjer oss</h2><a href="/annonsera">Bli en av dem →</a></div>
      ${sponsorGrid(activeAds())}
    </div>
  </section>
  <section class="wrap">
    <div class="band-head"><h2>Senaste från dagboken</h2><a href="/dagbok">Alla inlägg →</a></div>
    ${postCards(publishedPosts().slice(0, 3))}
  </section>`;
  return layout({ active: 'home', body, meta: { url: '/' } });
}

function annonsera({ renewAd, error, values = {} } = {}) {
  const s = db.data.settings;
  const pkgs = db.data.packages.filter((p) => p.active).sort((a, b) => a.months - b.months);
  const v = { ...(renewAd ? { company: renewAd.company, contactName: renewAd.contactName, email: renewAd.email, phone: renewAd.phone, website: renewAd.website, adText: renewAd.adText, orgNumber: renewAd.orgNumber, invoiceAddress: renewAd.invoiceAddress, invoiceRef: renewAd.invoiceRef, payment: renewAd.payment, packageId: renewAd.packageId } : {}), ...values };
  const selPkg = v.packageId || pkgs[0]?.id;
  const pay = v.payment || 'swish';
  const body = `
  ${pageHead('annonsera', 'Annonsera')}
  <div class="wrap narrow">
    ${sections('annonsera', { skipFirst: true })}
    ${renewAd ? `<div class="notice">Ni förlänger annonsen för <strong>${esc(renewAd.company)}</strong>. Den nya perioden börjar när nuvarande period slutar (${fmtDate(renewAd.endDate)}).</div>` : ''}
    ${error ? `<div class="notice notice-error">${esc(error)}</div>` : ''}
    <form class="order-form" method="post" action="/annonsera" enctype="multipart/form-data">
      ${renewAd ? `<input type="hidden" name="renewToken" value="${esc(renewAd.renewToken)}">` : ''}
      <fieldset>
        <legend><span class="step">1</span> Välj period</legend>
        <div class="packages">
          ${pkgs.map((p) => `
          <label class="package">
            <input type="radio" name="packageId" value="${p.id}" ${p.id === selPkg ? 'checked' : ''} required data-price="${p.price}" data-months="${p.months}">
            <span class="package-card">
              <span class="package-name">${esc(p.name)}</span>
              <span class="package-price">${kr(p.price)}</span>
              <span class="package-desc">${esc(p.description)}</span>
            </span>
          </label>`).join('')}
        </div>
        ${renewAd ? '' : `<label class="field field-sm">Önskat startdatum<input type="date" name="startDate" value="${esc(v.startDate || today())}" min="${today()}"></label>`}
      </fieldset>

      <fieldset>
        <legend><span class="step">2</span> Er annons</legend>
        <div class="grid-2">
          <label class="field">Företagsnamn *<input name="company" required maxlength="120" value="${esc(v.company)}"></label>
          <label class="field">Webbplats<input name="website" maxlength="200" placeholder="www.foretaget.se" value="${esc(v.website)}"></label>
        </div>
        <label class="field">Kort annonstext (valfritt)<input name="adText" maxlength="90" placeholder="T.ex. ”Bygg & renovering i Nordanstig”" value="${esc(v.adText)}"></label>
        <label class="field">Logotyp (PNG/JPG, valfritt)${renewAd?.logo ? ' – lämna tomt för att behålla nuvarande' : ''}<input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml"></label>
      </fieldset>

      <fieldset>
        <legend><span class="step">3</span> Kontaktperson</legend>
        <div class="grid-2">
          <label class="field">Namn *<input name="contactName" required maxlength="120" value="${esc(v.contactName)}"></label>
          <label class="field">Telefon<input name="phone" type="tel" maxlength="40" value="${esc(v.phone)}"></label>
        </div>
        <label class="field">E-post *<input name="email" type="email" required maxlength="160" value="${esc(v.email)}"><small>Hit skickar vi bekräftelse och en påminnelse innan annonsen går ut.</small></label>
      </fieldset>

      <fieldset>
        <legend><span class="step">4</span> Betalning</legend>
        <div class="pay-options">
          <label class="pay"><input type="radio" name="payment" value="swish" ${pay === 'swish' ? 'checked' : ''}><span><strong>Swish</strong><small>Betala direkt till ${esc(s.swishNumber)}</small></span></label>
          <label class="pay"><input type="radio" name="payment" value="faktura" ${pay === 'faktura' ? 'checked' : ''}><span><strong>Faktura</strong><small>För företag, ${esc(s.invoiceDueDays)} dagar netto</small></span></label>
        </div>
        <div class="invoice-fields" ${pay === 'faktura' ? '' : 'hidden'}>
          <div class="grid-2">
            <label class="field">Organisationsnummer *<input name="orgNumber" maxlength="20" placeholder="556677-8899" value="${esc(v.orgNumber)}"></label>
            <label class="field">Er referens<input name="invoiceRef" maxlength="80" value="${esc(v.invoiceRef)}"></label>
          </div>
          <label class="field">Fakturaadress *<textarea name="invoiceAddress" rows="3" maxlength="300">${esc(v.invoiceAddress)}</textarea></label>
        </div>
      </fieldset>

      <div class="order-summary">
        <div><span class="muted">Att betala</span><strong class="sum-price">–</strong></div>
        <button class="btn btn-lg" type="submit">Skicka beställning</button>
      </div>
      <p class="muted small">Annonsen publiceras när betalningen är registrerad. Den tas automatiskt bort när perioden är slut – vi mejlar er innan dess så att ni kan förlänga.</p>
    </form>
  </div>`;
  return layout({ title: 'Annonsera', active: 'annonsera', body, meta: { url: '/annonsera' } });
}

function tack(ad, qrDataUrl) {
  const s = db.data.settings;
  const body = `
  <div class="page-head"><div class="wrap narrow"><h1>Tack för ert stöd!</h1><p class="lead">Beställning <strong>#${ad.orderNo}</strong> är mottagen. En bekräftelse har skickats till ${esc(ad.email)}.</p></div></div>
  <div class="wrap narrow">
    <div class="receipt">
      <dl>
        <dt>Företag</dt><dd>${esc(ad.company)}</dd>
        <dt>Period</dt><dd>${esc(ad.packageName)} · ${fmtDate(ad.startDate)} – ${fmtDate(ad.endDate)}</dd>
        <dt>Belopp</dt><dd>${kr(ad.price)}</dd>
      </dl>
      ${ad.payment === 'swish' ? `
      <div class="swish-box">
        ${qrDataUrl ? `<img src="${qrDataUrl}" alt="Swish QR-kod" width="200" height="200">` : ''}
        <div>
          <h2>Betala med Swish</h2>
          <p>Skanna QR-koden i Swish-appen, eller betala manuellt:</p>
          <p class="swish-rows">Nummer: <strong>${esc(s.swishNumber)}</strong><br>Belopp: <strong>${kr(ad.price)}</strong><br>Meddelande: <strong>Annons ${ad.orderNo}</strong></p>
        </div>
      </div>` : `
      <div class="swish-box"><div><h2>Faktura</h2><p>Vi skickar en faktura till ${esc(ad.company)} (org.nr ${esc(ad.orgNumber)}). Betalningsvillkor ${esc(s.invoiceDueDays)} dagar.</p></div></div>`}
    </div>
    <p><a href="/">← Till startsidan</a></p>
  </div>`;
  return layout({ title: 'Tack', active: 'annonsera', body });
}

function dagbok() {
  const body = `${pageHead('dagbok', 'Dagbok')}<div class="wrap">${sections('dagbok', { skipFirst: true })}${postCards(publishedPosts())}</div>`;
  return layout({ title: 'Dagbok', active: 'dagbok', body, meta: { url: '/dagbok' } });
}

function post(p) {
  const s = db.data.settings;
  const url = s.baseUrl.replace(/\/$/, '') + '/dagbok/' + p.id;
  const shareText = `${p.title}\n\n${plain(p.body, 600)}\n\n${url}`;
  const body = `
  <article class="post">
    <div class="wrap narrow">
      <p class="eyebrow"><a href="${p.org === 'nkc' ? '/nkc' : '/dagbok'}">← ${p.org === 'nkc' ? 'Nordanstigs Kristna Center' : 'Dagbok'}</a></p>
      <h1>${esc(p.title)}</h1>
      <time datetime="${esc(p.date)}" class="muted">${fmtDate(p.date)}</time>
    </div>
    ${p.image ? `<div class="wrap post-hero"><img src="${esc(p.image)}" alt=""></div>` : ''}
    <div class="wrap narrow">
      <div class="prose">${richText(p.body)}</div>
      <div class="share" data-url="${esc(url)}" data-title="${esc(p.title)}" data-text="${esc(shareText)}" data-image="${esc(p.image || '')}">
        <span>Dela:</span>
        <a class="share-btn" href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}" target="_blank" rel="noopener">Facebook</a>
        <button class="share-btn js-native-share" hidden>Dela…</button>
        <button class="share-btn js-instagram">Instagram</button>
        <button class="share-btn js-copy">Kopiera länk</button>
      </div>
      <p class="share-hint" hidden></p>
    </div>
  </article>`;
  return layout({ title: p.title, active: p.org === 'nkc' ? 'nkc' : 'dagbok', body, meta: { type: 'article', ogTitle: p.title, description: plain(p.body, 200), image: p.image, url: '/dagbok/' + p.id } });
}

function galleri() {
  const items = [...db.data.gallery].sort((a, b) => (b.date || '').localeCompare(a.date || ''));
  const body = `${pageHead('galleri', 'Galleri')}<div class="wrap">${sections('galleri', { skipFirst: true })}${galleryItems(items)}</div>`;
  return layout({ title: 'Galleri', active: 'galleri', body, meta: { url: '/galleri' } });
}

function nkc() {
  const f = firstSection('nkc');
  const body = `
  <section class="nkc-hero">
    <div class="wrap nkc-hero-inner">
      <img src="/img/nkc-logo.png" alt="NKC – Nordanstigs Kristna Center" class="nkc-logo">
      <div><h1>${esc(f?.heading || 'Nordanstigs Kristna Center')}</h1><div class="prose">${richText(f?.body || '')}</div></div>
    </div>
  </section>
  <div class="wrap narrow">${sections('nkc', { skipFirst: true })}</div>
  <section class="wrap"><h2>Nyheter från NKC</h2>${postCards(publishedPosts('nkc'))}</section>
  <section class="wrap"><h2>Bilder</h2>${galleryItems(db.data.gallery.filter((g) => g.org === 'nkc'))}</section>`;
  return layout({ title: 'Nordanstigs Kristna Center', active: 'nkc', body, meta: { url: '/nkc' } });
}

function notFound() {
  return layout({ title: 'Sidan finns inte', body: '<div class="page-head"><div class="wrap narrow"><h1>Sidan finns inte</h1><p><a href="/">Till startsidan</a></p></div></div>' });
}

function simple(title, html) {
  return layout({ title, body: `<div class="page-head"><div class="wrap narrow"><h1>${esc(title)}</h1>${html}</div></div>` });
}

module.exports = { home, annonsera, tack, dagbok, post, galleri, nkc, notFound, simple, esc, fmtDate, kr, today, plain };
