const express = require('express');
const session = require('express-session');
const multer = require('multer');
const bcrypt = require('bcryptjs');
const sharp = require('sharp');
const QRCode = require('qrcode');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const db = require('./lib/db');
const views = require('./lib/views');
const { sendMail } = require('./lib/mail');
const { DEMO, seedDemo } = require('./lib/demo');
const { t, fmtDate } = require('./lib/i18n');

const PORT = process.env.PORT || 3000;
const ADMIN_V = crypto.createHash('sha1').update(fs.readFileSync(path.join(__dirname, 'admin', 'admin.js')) + fs.readFileSync(path.join(__dirname, 'admin', 'admin.css'))).digest('hex').slice(0, 6);
const app = express();
app.set('trust proxy', 1);
app.disable('x-powered-by');

// Sessionshemlighet sparas i data-mappen så att inloggningar överlever omstart.
const secretFile = path.join(db.DATA_DIR, 'session-secret');
if (!fs.existsSync(secretFile)) fs.writeFileSync(secretFile, crypto.randomBytes(32).toString('hex'));
app.use(session({
  secret: process.env.SESSION_SECRET || fs.readFileSync(secretFile, 'utf8'),
  resave: false, saveUninitialized: false, name: 'hs.sid',
  cookie: { httpOnly: true, sameSite: 'strict', secure: process.env.NODE_ENV === 'production', maxAge: 1000 * 60 * 60 * 12 },
}));
app.use(express.urlencoded({ extended: false, limit: '200kb' }));
app.use(express.json({ limit: '1mb' }));
// CSS och JS har versionsnummer i adressen (?v=...) och får cachas länge; allt annat kortare.
app.use(express.static(path.join(__dirname, 'public'), {
  setHeaders: (res, file) => res.setHeader('Cache-Control', /.(css|js)$/.test(file) ? 'public, max-age=31536000, immutable' : 'public, max-age=3600'),
}));
app.use('/uploads', express.static(db.UPLOAD_DIR, { maxAge: '7d' }));

// Språk: ?lang=en sparas i en cookie. Utan eget val blir det engelska på de
// domäner som står under Inställningar → Engelska domäner, annars svenska.
const bareHost = (h) => String(h || '').trim().toLowerCase().replace(/^https?:\/\//, '').replace(/[/:].*$/, '').replace(/^www\./, '');
const isEnglishHost = (host) => String(db.data.settings.enDomains || '').split(/[\s,;]+/).map(bareHost).filter(Boolean).includes(bareHost(host));
app.use((req, res, next) => {
  const q = req.query.lang;
  const cookie = /(?:^|;\s*)lang=(sv|en)/.exec(req.headers.cookie || '')?.[1];
  let lang = cookie || (isEnglishHost(req.hostname) ? 'en' : 'sv');
  if (q === 'sv' || q === 'en') {
    lang = q;
    res.cookie('lang', q, { maxAge: 365 * 864e5, sameSite: 'lax', httpOnly: true });
  }
  const u = new URL(req.originalUrl, 'http://x');
  u.searchParams.delete('lang');
  req.ctx = { lang, path: u.pathname + u.search };
  next();
});

// ---------- Hjälpfunktioner ----------
const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: 20 * 1024 * 1024, files: 4 },
  fileFilter: (req, f, cb) => cb(null, /^image\/(png|jpe?g|webp|gif|heic|heif|avif|svg\+xml)$/.test(f.mimetype)),
});

// Bilder skalas om och sparas som JPG (foton) eller PNG (logotyper, behåller transparens).
async function saveImage(file, { logo = false } = {}) {
  if (!file) return null;
  const name = db.id() + (logo ? '.png' : '.jpg');
  let img = sharp(file.buffer, { density: 200 }).rotate();
  if (logo) img = img.resize({ width: 600, height: 300, fit: 'inside', withoutEnlargement: true }).png();
  else img = img.resize({ width: 1800, height: 1800, fit: 'inside', withoutEnlargement: true }).jpeg({ quality: 82, mozjpeg: true });
  await img.toFile(path.join(db.UPLOAD_DIR, name));
  return '/uploads/' + name;
}
function removeImage(url) {
  if (url && url.startsWith('/uploads/')) fs.rm(path.join(db.UPLOAD_DIR, path.basename(url)), () => {});
}
function addMonths(dateStr, m) {
  const d = new Date(dateStr + 'T00:00:00Z');
  const day = d.getUTCDate();
  d.setUTCMonth(d.getUTCMonth() + Number(m));
  if (d.getUTCDate() < day) d.setUTCDate(0); // 31 jan + 1 mån = 28/29 feb
  return d.toISOString().slice(0, 10);
}
const isDate = (s) => /^\d{4}-\d{2}-\d{2}$/.test(String(s || ''));
const str = (v, max = 500) => String(v ?? '').trim().slice(0, max);
const isEmail = (s) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);
const baseUrl = () => db.data.settings.baseUrl.replace(/\/$/, '');
const org = (k) => db.data.settings.orgs[k] || db.data.settings.orgs.hosianna;
const nextOrderNo = () => db.data.ads.reduce((m, a) => Math.max(m, a.orderNo || 1000), 1000) + 1;
const swishPayload = (ad) => `C${org(ad.org).swish.replace(/\D/g, '')};${ad.price};Annons ${ad.orderNo};0`;
const owners = () => db.data.admins.filter((a) => a.role === 'owner' && a.status === 'active');

// ---------- Publika sidor ----------
const orgParam = (q) => (q === 'hosianna' || q === 'nkc' ? q : '');
app.get('/', (req, res) => res.send(views.home(req.ctx, orgParam(req.query.org))));
app.get('/dagbok', (req, res) => res.redirect(301, '/'));
app.get('/dagbok/:id', (req, res) => {
  const p = db.data.posts.find((x) => x.id === req.params.id && (x.published || req.session.adminId));
  if (!p) return res.status(404).send(views.notFound(req.ctx));
  res.send(views.post(req.ctx, p));
});
app.get('/galleri', (req, res) => res.send(views.galleri(req.ctx, orgParam(req.query.org))));
app.get('/hosiannaskolan', (req, res) => res.send(views.orgPage(req.ctx, 'hosianna')));
app.get('/nkc', (req, res) => res.send(views.orgPage(req.ctx, 'nkc')));

// Ge en gåva: Swish-kod för vald organisation och belopp
app.get('/ge', async (req, res) => {
  const k = db.ORGS.includes(req.query.org) ? req.query.org : null;
  const raw = req.query.belopp === 'other' ? req.query.annat : req.query.belopp;
  const n = Math.round(Number(raw));
  const amount = k && Number.isFinite(n) && n >= 1 && n <= 1000000 ? n : null;
  const num = k ? org(k).swish.replace(/\D/g, '') : '';
  const qr = amount && num ? await QRCode.toDataURL(`C${num};${amount};Gåva;0`, { margin: 1, width: 400 }) : null;
  res.send(views.gava(req.ctx, { org: k, amount, qr }));
});
app.get(['/gava', '/give'], (req, res) => res.redirect(301, '/ge'));

app.get('/annonsera', (req, res) => res.redirect(301, '/annonser' + (req.query.forlang ? '?forlang=' + encodeURIComponent(req.query.forlang) : '')));
app.get('/annonser', (req, res) => {
  let renewAd = null;
  if (req.query.forlang) {
    renewAd = db.data.ads.find((a) => a.renewToken === req.query.forlang);
    if (!renewAd) return res.send(views.simple(req.ctx, t(req.ctx.lang, 'invalid_link'), `<p>${t(req.ctx.lang, 'invalid_link_text')} <a href="/annonser">${t(req.ctx.lang, 'new_order')}</a>.</p>`));
  }
  res.send(views.annonser(req.ctx, { renewAd, values: { org: orgParam(req.query.org) || undefined } }));
});

app.post(['/annonser', '/annonsera'], upload.single('logo'), async (req, res) => {
  const b = req.body, { lang } = req.ctx, s = db.data.settings;
  const renewAd = b.renewToken ? db.data.ads.find((a) => a.renewToken === b.renewToken) : null;
  const pkg = db.data.packages.find((p) => p.id === b.packageId && p.active);
  const v = {
    org: b.org === 'nkc' ? 'nkc' : 'hosianna',
    company: str(b.company, 120), contactName: str(b.contactName, 120), email: str(b.email, 160), phone: str(b.phone, 40),
    website: str(b.website, 200), adText: str(b.adText, 90), payment: b.payment === 'faktura' ? 'faktura' : 'swish',
    orgNumber: str(b.orgNumber, 20), invoiceAddress: str(b.invoiceAddress, 300), invoiceRef: str(b.invoiceRef, 80),
    packageId: b.packageId, startDate: isDate(b.startDate) ? b.startDate : views.today(),
  };
  let error = null;
  if (!pkg) error = t(lang, 'err_package');
  else if (!v.company || !v.contactName) error = t(lang, 'err_required');
  else if (!isEmail(v.email)) error = t(lang, 'err_email');
  else if (v.payment === 'swish' && !org(v.org).swish) error = t(lang, 'err_no_swish');
  else if (v.payment === 'faktura' && (!/^\d{6}-?\d{4}$/.test(v.orgNumber) || !v.invoiceAddress)) error = t(lang, 'err_invoice');
  if (error) return res.status(400).send(views.annonser(req.ctx, { renewAd, error, values: v }));

  let logo = renewAd?.logo || null;
  try { if (req.file) logo = await saveImage(req.file, { logo: true }); }
  catch { return res.status(400).send(views.annonser(req.ctx, { renewAd, error: t(lang, 'err_logo'), values: v })); }

  let startDate = v.startDate < views.today() ? views.today() : v.startDate;
  if (renewAd) startDate = renewAd.endDate > views.today() ? renewAd.endDate : views.today();

  const ad = {
    id: db.id(), orderNo: nextOrderNo(), ...v, logo, lang,
    packageName: pkg.name, months: pkg.months, price: pkg.price,
    startDate, endDate: addMonths(startDate, pkg.months),
    status: 'ny', paid: false, renewToken: crypto.randomBytes(16).toString('hex'),
    renewalOf: renewAd?.id || null, reminderSentAt: null, createdAt: new Date().toISOString(), note: '',
  };
  db.data.ads.push(ad);
  if (renewAd) renewAd.renewedBy = ad.id;
  db.save();

  const o = org(ad.org);
  const en = lang === 'en';
  const payText = ad.payment === 'swish'
    ? (en ? `Pay by Swish to ${o.swish} (${o.name}).\nAmount: ${ad.price} SEK\nMessage: Annons ${ad.orderNo}` : `Betala med Swish till ${o.swish} (${o.name}).\nBelopp: ${ad.price} kr\nMeddelande: Annons ${ad.orderNo}`)
    : (en ? `We will send an invoice to ${ad.company}, reg. no. ${ad.orgNumber}. Payment terms ${s.invoiceDueDays} days.` : `Vi skickar en faktura till ${ad.company}, org.nr ${ad.orgNumber}. Betalningsvillkor ${s.invoiceDueDays} dagar.`);
  sendMail({
    to: ad.email,
    subject: en ? `Thank you for your order – ad #${ad.orderNo}` : `Tack för er beställning – annons #${ad.orderNo}`,
    text: en
      ? `Hello ${ad.contactName},\n\nThank you for supporting the rebuilding of ${o.name}.\n\nOrder: #${ad.orderNo}\nCompany: ${ad.company}\nPeriod: ${ad.startDate} – ${ad.endDate}\n\n${payText}\n\nThe ad will be published on ${baseUrl()} as soon as payment is registered.\n\nKind regards\n${o.name}`
      : `Hej ${ad.contactName}!\n\nTack för att ni stödjer återuppbyggnaden av ${o.name}.\n\nBeställning: #${ad.orderNo}\nFöretag: ${ad.company}\nPeriod: ${ad.packageName}, ${ad.startDate} – ${ad.endDate}\n\n${payText}\n\nAnnonsen publiceras på ${baseUrl()} så snart betalningen är registrerad.\n\nVarma hälsningar\n${o.name}`,
  });
  const notify = s.notifyEmail || owners()[0]?.email;
  if (notify) sendMail({
    to: notify,
    subject: `Ny annonsbeställning #${ad.orderNo} – ${ad.company} (${o.name}, ${ad.payment})`,
    text: `${ad.company} har beställt ${ad.packageName} för ${ad.price} kr till förmån för ${o.name}.\nBetalning: ${ad.payment}\nKontakt: ${ad.contactName}, ${ad.email}, ${ad.phone}\n${ad.payment === 'faktura' ? `Org.nr: ${ad.orgNumber}\nFakturaadress: ${ad.invoiceAddress}\nReferens: ${ad.invoiceRef}\n` : ''}\nHantera i admin: ${baseUrl()}/admin`,
  });
  req.session.lastOrder = ad.id;
  res.redirect(303, '/annonser/tack/' + ad.id);
});

app.get(['/annonser/tack/:id', '/annonsera/tack/:id'], async (req, res) => {
  const ad = db.data.ads.find((a) => a.id === req.params.id);
  if (!ad || (req.session.lastOrder !== ad.id && !req.session.adminId)) return res.status(404).send(views.notFound(req.ctx));
  const qr = ad.payment === 'swish' && org(ad.org).swish ? await QRCode.toDataURL(swishPayload(ad), { margin: 1, width: 400 }) : null;
  res.send(views.tack(req.ctx, ad, qr));
});

// ---------- Utgående annonser: påminnelse och avpublicering ----------
async function checkAds() {
  const today = views.today();
  const days = Number(db.data.settings.reminderDaysBefore) || 7;
  const limit = new Date(Date.now() + days * 864e5).toISOString().slice(0, 10);
  let changed = false;
  for (const ad of db.data.ads) {
    if (ad.status === 'aktiv' && ad.endDate <= today) { ad.status = 'utgången'; changed = true; }
    if (ad.status === 'aktiv' && !ad.reminderSentAt && !ad.renewedBy && ad.email && ad.endDate <= limit) {
      await sendReminder(ad); changed = true;
    }
  }
  if (changed) db.save();
}
// Påminnelsemejlet byggs från mallen under Admin → Utskick. {fält} byts mot annonsens uppgifter.
function reminderVars(ad) {
  const en = ad.lang === 'en', lang = en ? 'en' : 'sv', o = org(ad.org);
  const pkg = db.data.packages.find((p) => p.id === ad.packageId);
  const renewPrice = pkg && pkg.active !== false ? pkg.price : ad.price;
  const daysLeft = ad.endDate ? Math.max(0, Math.round((new Date(ad.endDate + 'T00:00:00Z') - new Date(views.today() + 'T00:00:00Z')) / 864e5)) : '';
  return {
    kontaktperson: ad.contactName || ad.company || '', företag: ad.company || '', organisation: o.name,
    slutdatum: ad.endDate ? fmtDate(lang, ad.endDate) : '', startdatum: ad.startDate ? fmtDate(lang, ad.startDate) : '', dagar_kvar: daysLeft,
    paket: pkg ? (en && pkg.name_en ? pkg.name_en : pkg.name) : ad.packageName || '',
    pris: views.kr(ad.price || 0, lang), förnyelsepris: views.kr(renewPrice || 0, lang),
    prisalternativ: db.data.packages.filter((p) => p.active !== false).map((p) => `– ${en && p.name_en ? p.name_en : p.name}: ${views.kr(p.price, lang)}`).join('\n'),
    förnyelselänk: `${baseUrl()}/annonser?forlang=${ad.renewToken}${en ? '&lang=en' : ''}`,
    ordernummer: ad.orderNo || '', webbplats: baseUrl(),
  };
}
const fillTpl = (tpl, vars) => String(tpl || '').replace(/\{([\wåäöÅÄÖ_]+)\}/g, (m, k) => (vars[k] !== undefined ? String(vars[k]) : m));
function reminderMail(ad, tpl = db.data.mailTemplates.reminder) {
  const en = ad.lang === 'en', vars = reminderVars(ad);
  const subject = (en && tpl.subject_en) || tpl.subject, body = (en && tpl.body_en) || tpl.body;
  return { subject: fillTpl(subject, vars), text: fillTpl(body, vars) };
}
async function sendReminder(ad) {
  ad.reminderSentAt = new Date().toISOString();
  return sendMail({ to: ad.email, ...reminderMail(ad) });
}
setInterval(() => checkAds().catch(console.error), 60 * 60 * 1000);
setTimeout(() => checkAds().catch(console.error), 3000);

// ---------- Admin: konton ----------
// Det finns ingen öppen registrering. Den första administratören (ägaren) skapas
// från miljövariablerna ADMIN_EMAIL och ADMIN_PASSWORD, eller med
// `node scripts/create-admin.js`. Andra kan ansöka; ägaren godkänner.
async function bootstrapOwner() {
  const email = str(process.env.ADMIN_EMAIL, 160).toLowerCase(), pw = process.env.ADMIN_PASSWORD || '';
  if (!email || !pw || owners().length) return;
  const existing = db.data.admins.find((a) => a.email.toLowerCase() === email);
  if (existing) Object.assign(existing, { role: 'owner', status: 'active' });
  else db.data.admins.push({ id: db.id(), email, name: '', hash: await bcrypt.hash(pw, 12), role: 'owner', status: 'active', createdAt: new Date().toISOString() });
  db.save();
  console.log(`Ägare för adminpanelen: ${email}`);
}

const attempts = new Map();
function limited(key, max, minutes) {
  const now = Date.now(), a = attempts.get(key) || { n: 0, reset: now + minutes * 60e3 };
  if (now > a.reset) { a.n = 0; a.reset = now + minutes * 60e3; }
  a.n++; attempts.set(key, a);
  return a.n > max;
}

app.get('/admin', (req, res) => {
  if (!currentAdmin(req)) return res.send(adminLogin(req));
  res.set('Cache-Control', 'no-store');
  res.type('html').send(fs.readFileSync(path.join(__dirname, 'admin', 'admin.html'), 'utf8').replace(/{{v}}/g, views.ASSET_V + ADMIN_V));
});
app.get('/admin/admin.js', requireAdminPage, (req, res) => res.sendFile(path.join(__dirname, 'admin', 'admin.js')));
app.get('/admin/admin.css', (req, res) => res.sendFile(path.join(__dirname, 'admin', 'admin.css')));

app.post('/admin/login', async (req, res) => {
  if (limited('login:' + req.ip, 8, 10)) return res.status(429).send(adminLogin(req, 'För många försök. Vänta tio minuter.'));
  const login = str(req.body.email, 160).toLowerCase();
  const u = db.data.admins.find((a) => a.email.toLowerCase() === login);
  if (!u || !(await bcrypt.compare(String(req.body.password || ''), u.hash))) return res.status(401).send(adminLogin(req, 'Fel e-post eller lösenord.'));
  if (u.status !== 'active') return res.status(403).send(adminLogin(req, 'Ditt konto väntar på att godkännas av huvudadministratören.'));
  attempts.delete('login:' + req.ip);
  req.session.regenerate(() => { req.session.adminId = u.id; res.redirect(303, '/admin'); });
});
app.post('/admin/logout', (req, res) => req.session.destroy(() => res.redirect(303, '/')));

app.get('/admin/ansok', (req, res) => res.send(applyForm(req)));
app.post('/admin/ansok', async (req, res) => {
  const name = str(req.body.name, 120), email = str(req.body.email, 160).toLowerCase(), pw = String(req.body.password || ''), why = str(req.body.message, 1000);
  if (limited('apply:' + req.ip, 3, 60)) return res.status(429).send(applyForm(req, 'För många ansökningar. Försök igen senare.'));
  if (!name || !isEmail(email) || pw.length < 10) return res.status(400).send(applyForm(req, 'Fyll i namn, en giltig e-postadress och ett lösenord på minst 10 tecken.'));
  if (db.data.admins.some((a) => a.email.toLowerCase() === email)) return res.status(400).send(applyForm(req, 'Det finns redan ett konto eller en ansökan för den e-postadressen.'));
  db.data.admins.push({ id: db.id(), email, name, message: why, hash: await bcrypt.hash(pw, 12), role: 'admin', status: 'pending', createdAt: new Date().toISOString() });
  db.save();
  for (const o of owners()) sendMail({ to: o.email, subject: `Ny ansökan om administratörskonto: ${name}`, text: `${name} (${email}) vill bli administratör.\n\n${why}\n\nGodkänn eller avslå under Inställningar → Administratörer:\n${baseUrl()}/admin#settings` });
  res.send(views.simple(req.ctx, 'Tack för din ansökan', '<p>Huvudadministratören har fått din ansökan. När den är godkänd kan du logga in med din e-postadress och ditt lösenord.</p><p><a href="/admin">Till inloggningen</a></p>'));
});

function adminLogin(req, error) {
  const none = !db.data.admins.some((a) => a.status === 'active');
  return views.simple(req.ctx, 'Logga in', `
    ${none ? '<div class="notice">Ingen administratör är konfigurerad ännu. Sätt miljövariablerna <code>ADMIN_EMAIL</code> och <code>ADMIN_PASSWORD</code> och starta om, eller kör <code>node scripts/create-admin.js</code>.</div>' : ''}
    ${error ? `<div class="notice notice-error" role="alert">${views.esc(error)}</div>` : ''}
    <form method="post" action="/admin/login" class="login-form">
      <label class="field">E-post<input name="email" required autocomplete="username"></label>
      <label class="field">Lösenord<input name="password" type="password" required autocomplete="current-password"></label>
      <button class="btn" type="submit">Logga in</button>
    </form>
    <p class="muted small" style="margin-top:24px">Vill du hjälpa till som administratör? <a href="/admin/ansok">Ansök om ett konto</a> – huvudadministratören godkänner.</p>`);
}
function applyForm(req, error) {
  return views.simple(req.ctx, 'Ansök om administratörskonto', `
    <p>Din ansökan skickas till huvudadministratören, som godkänner eller avslår den.</p>
    ${error ? `<div class="notice notice-error" role="alert">${views.esc(error)}</div>` : ''}
    <form method="post" action="/admin/ansok" class="login-form">
      <label class="field">Namn<input name="name" required maxlength="120" autocomplete="name"></label>
      <label class="field">E-post<input name="email" type="email" required maxlength="160" autocomplete="email"></label>
      <label class="field">Välj lösenord (minst 10 tecken)<input name="password" type="password" required minlength="10" autocomplete="new-password"></label>
      <label class="field">Vem är du och vad vill du hjälpa till med?<textarea name="message" rows="3" maxlength="1000"></textarea></label>
      <button class="btn" type="submit">Skicka ansökan</button>
    </form>`);
}
function currentAdmin(req) {
  const u = req.session.adminId && db.data.admins.find((a) => a.id === req.session.adminId);
  return u && u.status === 'active' ? u : null;
}
function requireAdminPage(req, res, next) { if (!currentAdmin(req)) return res.redirect('/admin'); next(); }
function requireAdmin(req, res, next) {
  req.admin = currentAdmin(req);
  if (!req.admin) return res.status(401).json({ error: 'Inte inloggad' });
  if (req.method !== 'GET' && req.get('X-Requested-With') !== 'admin') return res.status(403).json({ error: 'Ogiltig begäran' });
  next();
}
function requireOwner(req, res, next) {
  if (req.admin.role !== 'owner') return res.status(403).json({ error: 'Bara huvudadministratören kan göra detta.' });
  next();
}

// ---------- Admin-API ----------
const api = express.Router();
api.use(requireAdmin);

api.get('/state', (req, res) => {
  const d = db.data, isOwner = req.admin.role === 'owner';
  res.json({
    me: { id: req.admin.id, email: req.admin.email, role: req.admin.role },
    demo: DEMO,
    admins: d.admins.map(({ id, email, name, role, status, message, createdAt }) => ({ id, email, name, role, status, message: isOwner ? message : undefined, createdAt })),
    settings: { ...d.settings, smtp: isOwner ? { ...d.settings.smtp, pass: d.settings.smtp.pass ? '********' : '' } : null },
    heroSlides: d.heroSlides, homeMedia: d.homeMedia, mailTemplates: d.mailTemplates, packages: d.packages, sections: d.sections, ads: d.ads, posts: d.posts, gallery: d.gallery, mailLog: d.mailLog.slice(0, 100),
    today: views.today(),
  });
});

const PAGES = ['home', 'info', 'gava', 'annonser', 'galleri', 'hosianna', 'nkc'];
const ok = (res, extra = {}) => { db.save(); res.json({ ok: true, ...extra }); };
const findOr404 = (list, id, res) => { const x = list.find((i) => i.id === id); if (!x) res.status(404).json({ error: 'Hittades inte' }); return x; };
const orgOf = (v) => (v === 'nkc' ? 'nkc' : 'hosianna');

// Texter
function applySection(x, b) {
  x.heading = str(b.heading, 200); x.body = str(b.body, 20000);
  x.heading_en = str(b.heading_en, 200); x.body_en = str(b.body_en, 20000);
  if (b.order !== undefined) x.order = Number(b.order) || 0;
}
api.post('/sections', upload.single('image'), async (req, res) => {
  const b = req.body; if (!PAGES.includes(b.page)) return res.status(400).json({ error: 'Okänd sida' });
  const max = Math.max(0, ...db.data.sections.filter((s) => s.page === b.page).map((s) => s.order));
  const x = { id: db.id(), page: b.page, order: max + 1, image: await saveImage(req.file) };
  applySection(x, b); x.order = max + 1;
  db.data.sections.push(x); ok(res, { item: x });
});
api.put('/sections/:id', upload.single('image'), async (req, res) => {
  const x = findOr404(db.data.sections, req.params.id, res); if (!x) return;
  if (req.body.orderOnly === '1') x.order = Number(req.body.order) || 0; else applySection(x, req.body);
  if (req.file) { removeImage(x.image); x.image = await saveImage(req.file); }
  if (req.body.removeImage === '1') { removeImage(x.image); x.image = null; }
  ok(res);
});
api.delete('/sections/:id', (req, res) => {
  const x = findOr404(db.data.sections, req.params.id, res); if (!x) return;
  removeImage(x.image); db.data.sections = db.data.sections.filter((s) => s !== x); ok(res);
});

// Annonspaket
function applyPackage(x, b) {
  Object.assign(x, { name: str(b.name, 80), name_en: str(b.name_en, 80), months: Math.max(1, parseInt(b.months) || 1), price: Math.max(0, parseInt(b.price) || 0),
    description: str(b.description, 300), description_en: str(b.description_en, 300), active: b.active === true || b.active === '1' });
}
api.post('/packages', (req, res) => { const x = { id: db.id() }; applyPackage(x, req.body); db.data.packages.push(x); ok(res, { item: x }); });
api.put('/packages/:id', (req, res) => { const x = findOr404(db.data.packages, req.params.id, res); if (!x) return; applyPackage(x, req.body); ok(res); });
api.delete('/packages/:id', (req, res) => { db.data.packages = db.data.packages.filter((p) => p.id !== req.params.id); ok(res); });

// Annonser (skapa/redigera manuellt)
function applyAd(x, b) {
  for (const k of ['company', 'contactName', 'email', 'phone', 'website', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'note', 'packageName']) if (b[k] !== undefined) x[k] = str(b[k], k === 'note' || k === 'invoiceAddress' ? 1000 : 200);
  if (b.org) x.org = orgOf(b.org);
  if (b.payment) x.payment = b.payment === 'faktura' ? 'faktura' : 'swish';
  if (b.price !== undefined) x.price = Math.max(0, parseInt(b.price) || 0);
  if (isDate(b.startDate)) x.startDate = b.startDate;
  if (isDate(b.endDate)) x.endDate = b.endDate;
  if (b.paid !== undefined) x.paid = b.paid === true || b.paid === 'true' || b.paid === '1';
  if (['ny', 'aktiv', 'utgången', 'avböjd'].includes(b.status)) x.status = b.status;
  if (!x.endDate || x.endDate <= x.startDate) return 'Slutdatum måste vara efter startdatum.';
  if (x.status === 'aktiv' && x.endDate <= views.today()) x.status = 'utgången';
  return null;
}
api.post('/ads', upload.single('logo'), async (req, res) => {
  const x = { id: db.id(), orderNo: nextOrderNo(), org: 'hosianna', company: '', contactName: '', email: '', phone: '', website: '', adText: '', payment: 'faktura', orgNumber: '', invoiceAddress: '', invoiceRef: '', packageName: 'Manuell', months: null, price: 0, startDate: views.today(), endDate: null, status: 'aktiv', paid: true, lang: 'sv', renewToken: crypto.randomBytes(16).toString('hex'), renewalOf: null, reminderSentAt: null, createdAt: new Date().toISOString(), note: '', logo: null };
  const err = applyAd(x, req.body); if (err) return res.status(400).json({ error: err });
  if (!x.company) return res.status(400).json({ error: 'Ange företagsnamn.' });
  if (req.file) x.logo = await saveImage(req.file, { logo: true });
  db.data.ads.push(x); ok(res, { item: x });
  checkAds().catch(console.error);
});
api.put('/ads/:id', upload.single('logo'), async (req, res) => {
  const x = findOr404(db.data.ads, req.params.id, res); if (!x) return;
  const copy = { ...x };
  const err = applyAd(copy, req.body); if (err) return res.status(400).json({ error: err });
  if (copy.endDate !== x.endDate) copy.reminderSentAt = null; // ny period -> ny påminnelse
  Object.assign(x, copy);
  if (req.file) { removeImage(x.logo); x.logo = await saveImage(req.file, { logo: true }); }
  if (req.body.removeLogo === '1') { removeImage(x.logo); x.logo = null; }
  ok(res);
  checkAds().catch(console.error);
});
api.delete('/ads/:id', (req, res) => {
  const x = findOr404(db.data.ads, req.params.id, res); if (!x) return;
  if (!db.data.ads.some((a) => a !== x && a.logo === x.logo)) removeImage(x.logo);
  db.data.ads = db.data.ads.filter((a) => a !== x); ok(res);
});
api.post('/ads/:id/remind', async (req, res) => {
  const x = findOr404(db.data.ads, req.params.id, res); if (!x) return;
  if (!x.email) return res.status(400).json({ error: 'Annonsen saknar e-postadress.' });
  const r = await sendReminder(x); ok(res, { status: r.status });
});

// Mejlmall för påminnelsen: spara, återställ, förhandsgranska och testa
const cleanTpl = (b) => ({ subject: str(b.subject, 200), body: str(b.body, 5000), subject_en: str(b.subject_en, 200), body_en: str(b.body_en, 5000) });
// Exempelannons när det inte finns någon riktig att förhandsgranska med.
const sampleAd = (lang = 'sv') => {
  const p = db.data.packages.find((x) => x.active !== false) || { id: null, name: '1 månad', price: 300 };
  return { org: 'hosianna', lang, company: 'Exempelföretaget AB', contactName: 'Anna Andersson', email: '', packageId: p.id, packageName: p.name, price: p.price, orderNo: 1234, renewToken: 'exempel', startDate: views.today(), endDate: new Date(Date.now() + (Number(db.data.settings.reminderDaysBefore) || 7) * 864e5).toISOString().slice(0, 10) };
};
api.put('/mail-template', (req, res) => {
  const t = cleanTpl(req.body);
  if (!t.subject || !t.body) return res.status(400).json({ error: 'Ämne och text på svenska måste fyllas i.' });
  db.data.mailTemplates.reminder = t; ok(res);
});
api.post('/mail-template/reset', (req, res) => { db.data.mailTemplates.reminder = db.seedMailTemplates().reminder; ok(res); });
api.post('/mail-template/preview', (req, res) => {
  const ad = db.data.ads.find((a) => a.id === req.body.adId) || sampleAd(req.body.lang === 'en' ? 'en' : 'sv');
  const tpl = cleanTpl(req.body);
  res.json({ to: ad.email || '(exempel)', ...reminderMail({ ...ad, lang: req.body.lang === 'en' ? 'en' : ad.lang }, tpl.subject ? tpl : db.data.mailTemplates.reminder) });
});
api.post('/mail-template/test', async (req, res) => {
  const ad = db.data.ads.find((a) => a.id === req.body.adId) || sampleAd(req.body.lang === 'en' ? 'en' : 'sv');
  const m = reminderMail({ ...ad, lang: req.body.lang === 'en' ? 'en' : ad.lang });
  const r = await sendMail({ to: req.admin.email, subject: '[Test] ' + m.subject, text: m.text });
  res.json({ ok: true, status: r.status, to: req.admin.email });
});

// Dagbok
async function applyPost(x, req) {
  const b = req.body;
  x.title = str(b.title, 200); x.body = str(b.body, 50000);
  x.title_en = str(b.title_en, 200); x.body_en = str(b.body_en, 50000);
  x.date = isDate(b.date) ? b.date : x.date || views.today();
  x.published = b.published === '1' || b.published === 'true';
  x.org = orgOf(b.org);
  if (req.file) { removeImage(x.image); x.image = await saveImage(req.file); }
  if (b.removeImage === '1') { removeImage(x.image); x.image = null; }
}
api.post('/posts', upload.single('image'), async (req, res) => {
  const x = { id: db.id(), image: null, createdAt: new Date().toISOString() };
  await applyPost(x, req); if (!x.title) return res.status(400).json({ error: 'Ange en rubrik.' });
  db.data.posts.push(x); ok(res, { item: x });
});
api.put('/posts/:id', upload.single('image'), async (req, res) => {
  const x = findOr404(db.data.posts, req.params.id, res); if (!x) return;
  await applyPost(x, req); ok(res);
});
api.delete('/posts/:id', (req, res) => {
  const x = findOr404(db.data.posts, req.params.id, res); if (!x) return;
  removeImage(x.image); db.data.posts = db.data.posts.filter((p) => p !== x); ok(res);
});

// Startbildspel med bilder från branden
const heroUpload = multer({ storage: multer.memoryStorage(), limits: { fileSize: 20 * 1024 * 1024, files: 20 } });
const isImage = (f) => /^image\/(png|jpe?g|webp|gif|heic|heif|avif)$/.test(f.mimetype);
const nextHeroOrder = () => Math.max(0, ...db.data.heroSlides.map((s) => s.order)) + 1;
api.post('/hero', heroUpload.array('images', 20), async (req, res) => {
  const files = (req.files || []).filter(isImage);
  if (!files.length) return res.status(400).json({ error: 'Välj minst en bild.' });
  for (const f of files) {
    db.data.heroSlides.push({ id: db.id(), image: await saveImage(f), caption: str(req.body.caption, 200), caption_en: str(req.body.caption_en, 200), order: nextHeroOrder() });
  }
  ok(res, { added: files.length });
});
api.put('/hero/:id', heroUpload.single('image'), async (req, res) => {
  const x = findOr404(db.data.heroSlides, req.params.id, res); if (!x) return;
  if (req.body.orderOnly === '1') x.order = Number(req.body.order) || 0;
  else { x.caption = str(req.body.caption, 200); x.caption_en = str(req.body.caption_en, 200); }
  if (req.file && isImage(req.file)) { removeImage(x.image); x.image = await saveImage(req.file); }
  ok(res);
});
api.delete('/hero/:id', (req, res) => {
  const x = findOr404(db.data.heroSlides, req.params.id, res); if (!x) return;
  removeImage(x.image); db.data.heroSlides = db.data.heroSlides.filter((s) => s !== x); ok(res);
});

// Bild- eller videoplatserna på startsidan (a och b)
const mediaUpload = multer({ storage: multer.memoryStorage(), limits: { fileSize: 80 * 1024 * 1024, files: 1 } });
const VIDEO_EXT = { 'video/mp4': '.mp4', 'video/webm': '.webm', 'video/quicktime': '.mov' };
api.put('/media/:slot', mediaUpload.single('file'), async (req, res) => {
  const slot = req.params.slot;
  if (!['a', 'b'].includes(slot)) return res.status(404).json({ error: 'Okänd plats' });
  const b = req.body, all = (db.data.homeMedia = db.data.homeMedia || {});
  const m = (all[slot] = all[slot] || { type: 'image', src: '', caption: '', caption_en: '', autoplay: false });
  if (b.remove === '1') { removeImage(m.src); Object.assign(m, { type: 'image', src: '' }); return ok(res); }
  const type = ['image', 'video', 'youtube'].includes(b.type) ? b.type : m.type;
  m.caption = str(b.caption, 200); m.caption_en = str(b.caption_en, 200); m.autoplay = b.autoplay === '1';
  if (type === 'youtube') {
    const url = str(b.url, 300);
    if (!/^https:\/\/(www\.|m\.)?(youtube\.com|youtu\.be|youtube-nocookie\.com)\//.test(url)) return res.status(400).json({ error: 'Klistra in en länk till YouTube, t.ex. https://www.youtube.com/watch?v=…' });
    if (m.src !== url) removeImage(m.src);
    Object.assign(m, { type, src: url });
  } else if (req.file) {
    if (type === 'video') {
      const ext = VIDEO_EXT[req.file.mimetype];
      if (!ext) return res.status(400).json({ error: 'Videon måste vara mp4, webm eller mov.' });
      const name = db.id() + ext;
      fs.writeFileSync(path.join(db.UPLOAD_DIR, name), req.file.buffer);
      removeImage(m.src); Object.assign(m, { type, src: '/uploads/' + name });
    } else {
      if (!isImage(req.file)) return res.status(400).json({ error: 'Välj en bildfil.' });
      const src = await saveImage(req.file);
      removeImage(m.src); Object.assign(m, { type, src });
    }
  } else if (type !== m.type) return res.status(400).json({ error: type === 'video' ? 'Välj en videofil.' : 'Välj en bild.' });
  ok(res);
});

// Galleri
const galleryUpload = upload.fields([{ name: 'before', maxCount: 1 }, { name: 'after', maxCount: 1 }]);
async function applyGallery(x, req) {
  const b = req.body, f = req.files || {};
  x.title = str(b.title, 200); x.caption = str(b.caption, 500);
  x.title_en = str(b.title_en, 200); x.caption_en = str(b.caption_en, 500);
  x.date = isDate(b.date) ? b.date : x.date || views.today();
  x.org = orgOf(b.org);
  for (const k of ['before', 'after']) {
    if (f[k]?.[0]) { removeImage(x[k]); x[k] = await saveImage(f[k][0]); }
    if (b['remove_' + k] === '1') { removeImage(x[k]); x[k] = null; }
  }
}
api.post('/gallery', galleryUpload, async (req, res) => {
  const x = { id: db.id(), before: null, after: null };
  await applyGallery(x, req);
  if (!x.before && !x.after) return res.status(400).json({ error: 'Ladda upp minst en bild.' });
  db.data.gallery.push(x); ok(res, { item: x });
});
api.put('/gallery/:id', galleryUpload, async (req, res) => {
  const x = findOr404(db.data.gallery, req.params.id, res); if (!x) return;
  await applyGallery(x, req); ok(res);
});
api.delete('/gallery/:id', (req, res) => {
  const x = findOr404(db.data.gallery, req.params.id, res); if (!x) return;
  removeImage(x.before); removeImage(x.after); db.data.gallery = db.data.gallery.filter((g) => g !== x); ok(res);
});

// Inställningar (bara huvudadministratören – här finns Swishnummer och e-postserver)
api.put('/settings', requireOwner, (req, res) => {
  const b = req.body, s = db.data.settings;
  for (const k of ['siteName', 'siteName_en', 'tagline', 'tagline_en', 'baseUrl', 'notifyEmail', 'enDomains']) if (b[k] !== undefined) s[k] = str(b[k], 300);
  if (b.invoiceDueDays !== undefined) s.invoiceDueDays = Math.max(0, parseInt(b.invoiceDueDays) || 30);
  if (b.reminderDaysBefore !== undefined) s.reminderDaysBefore = Math.max(1, parseInt(b.reminderDaysBefore) || 7);
  if (b.slideSeconds !== undefined) s.slideSeconds = Math.min(30, Math.max(2, parseInt(b.slideSeconds) || 5));
  for (const k of db.ORGS) if (b.orgs?.[k]) {
    for (const f of ['name', 'website', 'email', 'phone', 'address', 'orgNumber', 'swish', 'bankgiro', 'facebook', 'instagram']) if (b.orgs[k][f] !== undefined) s.orgs[k][f] = str(b.orgs[k][f], 300);
    const money = (v) => Math.max(0, Math.round(Number(String(v).replace(/[\s ]/g, '').replace(',', '.')) || 0));
    if (b.orgs[k].goal !== undefined) s.orgs[k].goal = money(b.orgs[k].goal);
    if (b.orgs[k].raised !== undefined) {
      const r = money(b.orgs[k].raised);
      if (r !== s.orgs[k].raised) { s.orgs[k].raised = r; s.orgs[k].raisedDate = views.today(); }
    }
  }
  if (b.smtp && !DEMO) {
    s.smtp.host = str(b.smtp.host, 200); s.smtp.port = parseInt(b.smtp.port) || 587; s.smtp.secure = !!b.smtp.secure;
    s.smtp.user = str(b.smtp.user, 200); s.smtp.from = str(b.smtp.from, 200);
    if (b.smtp.pass && b.smtp.pass !== '********') s.smtp.pass = String(b.smtp.pass);
  }
  ok(res);
});
api.post('/test-mail', requireOwner, async (req, res) => {
  if (DEMO) return res.status(403).json({ error: 'Inte tillgängligt i testversionen.' });
  const r = await sendMail({ to: req.admin.email, subject: 'Testmejl från webbplatsen', text: 'Det här är ett testmejl. E-postinställningarna fungerar!' });
  res.json({ ok: r.status === 'skickat', status: r.status });
});

// Administratörer: bara huvudadministratören lägger till, godkänner och tar bort.
api.post('/admins', requireOwner, async (req, res) => {
  const email = str(req.body.email, 160).toLowerCase(), name = str(req.body.name, 120), pw = String(req.body.password || '');
  if (!isEmail(email) || pw.length < 10) return res.status(400).json({ error: 'Ange en giltig e-postadress och ett lösenord på minst 10 tecken.' });
  if (db.data.admins.some((a) => a.email.toLowerCase() === email)) return res.status(400).json({ error: 'E-postadressen finns redan.' });
  db.data.admins.push({ id: db.id(), email, name, hash: await bcrypt.hash(pw, 12), role: 'admin', status: 'active', createdAt: new Date().toISOString() });
  ok(res);
});
api.post('/admins/:id/approve', requireOwner, (req, res) => {
  const x = findOr404(db.data.admins, req.params.id, res); if (!x) return;
  x.status = 'active'; ok(res);
  sendMail({ to: x.email, subject: 'Ditt administratörskonto är godkänt', text: `Hej ${x.name}!\n\nDu kan nu logga in på ${baseUrl()}/admin med din e-postadress och det lösenord du valde.` });
});
api.delete('/admins/:id', requireOwner, (req, res) => {
  if (req.params.id === req.admin.id) return res.status(400).json({ error: 'Du kan inte ta bort dig själv.' });
  db.data.admins = db.data.admins.filter((a) => a.id !== req.params.id); ok(res);
});
api.put('/admins/me/password', async (req, res) => {
  if (DEMO && req.admin.role !== 'owner') return res.status(403).json({ error: 'Inte tillgängligt i testversionen.' });
  if (!(await bcrypt.compare(String(req.body.current || ''), req.admin.hash))) return res.status(400).json({ error: 'Nuvarande lösenord stämmer inte.' });
  if (String(req.body.password || '').length < 10) return res.status(400).json({ error: 'Nytt lösenord måste vara minst 10 tecken.' });
  req.admin.hash = await bcrypt.hash(String(req.body.password), 12); ok(res);
});

app.use('/api/admin', api);

app.use((err, req, res, next) => {
  console.error(err);
  if (req.path.startsWith('/api/')) return res.status(err.status || 500).json({ error: err.code === 'LIMIT_FILE_SIZE' ? 'Filen är för stor (max 20 MB för bilder, 80 MB för video).' : 'Något gick fel.' });
  res.status(500).send(views.simple(req.ctx || { lang: 'sv', path: '/' }, 'Något gick fel', '<p>Försök igen om en stund.</p>'));
});
app.use((req, res) => res.status(404).send(views.notFound(req.ctx)));

(async () => {
  await bootstrapOwner();
  await seedDemo();
  app.listen(PORT, () => console.log(`Webbplatsen körs på http://localhost:${PORT}`));
})().catch((e) => { console.error(e); process.exit(1); });
