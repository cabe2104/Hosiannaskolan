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

const PORT = process.env.PORT || 3000;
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
app.use(express.static(path.join(__dirname, 'public'), { maxAge: '1h' }));
app.use('/uploads', express.static(db.UPLOAD_DIR, { maxAge: '7d' }));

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
const swishDigits = () => db.data.settings.swishNumber.replace(/\D/g, '');
const baseUrl = () => db.data.settings.baseUrl.replace(/\/$/, '');

function swishPayload(ad) {
  return `C${swishDigits()};${ad.price};Annons ${ad.orderNo};0`;
}

// ---------- Publika sidor ----------
app.get('/', (req, res) => res.send(views.home()));
app.get('/dagbok', (req, res) => res.send(views.dagbok()));
app.get('/dagbok/:id', (req, res) => {
  const p = db.data.posts.find((x) => x.id === req.params.id && (x.published || req.session.adminId));
  if (!p) return res.status(404).send(views.notFound());
  res.send(views.post(p));
});
app.get('/galleri', (req, res) => res.send(views.galleri()));
app.get('/nkc', (req, res) => res.send(views.nkc()));

app.get('/annonsera', (req, res) => {
  let renewAd = null;
  if (req.query.forlang) {
    renewAd = db.data.ads.find((a) => a.renewToken === req.query.forlang);
    if (!renewAd) return res.send(views.simple('Länken är ogiltig', '<p>Förlängningslänken hittades inte. <a href="/annonsera">Gör en ny beställning</a>.</p>'));
  }
  res.send(views.annonsera({ renewAd }));
});

app.post('/annonsera', upload.single('logo'), async (req, res) => {
  const b = req.body;
  const s = db.data.settings;
  const renewAd = b.renewToken ? db.data.ads.find((a) => a.renewToken === b.renewToken) : null;
  const pkg = db.data.packages.find((p) => p.id === b.packageId && p.active);
  const v = {
    company: str(b.company, 120), contactName: str(b.contactName, 120), email: str(b.email, 160), phone: str(b.phone, 40),
    website: str(b.website, 200), adText: str(b.adText, 90), payment: b.payment === 'faktura' ? 'faktura' : 'swish',
    orgNumber: str(b.orgNumber, 20), invoiceAddress: str(b.invoiceAddress, 300), invoiceRef: str(b.invoiceRef, 80),
    packageId: b.packageId, startDate: isDate(b.startDate) ? b.startDate : views.today(),
  };
  let error = null;
  if (!pkg) error = 'Välj en annonsperiod.';
  else if (!v.company || !v.contactName) error = 'Fyll i företagsnamn och kontaktperson.';
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email)) error = 'Ange en giltig e-postadress.';
  else if (v.payment === 'faktura' && (!/^\d{6}-?\d{4}$/.test(v.orgNumber) || !v.invoiceAddress)) error = 'För faktura behövs organisationsnummer (XXXXXX-XXXX) och fakturaadress.';
  if (error) return res.status(400).send(views.annonsera({ renewAd, error, values: v }));

  let logo = renewAd?.logo || null;
  try { if (req.file) logo = await saveImage(req.file, { logo: true }); }
  catch { return res.status(400).send(views.annonsera({ renewAd, error: 'Logotypen kunde inte läsas. Prova en PNG eller JPG.', values: v })); }

  let startDate = v.startDate < views.today() ? views.today() : v.startDate;
  if (renewAd) startDate = renewAd.endDate > views.today() ? renewAd.endDate : views.today();

  const orderNo = db.data.ads.reduce((m, a) => Math.max(m, a.orderNo || 1000), 1000) + 1;
  const ad = {
    id: db.id(), orderNo, ...v, logo,
    packageName: pkg.name, months: pkg.months, price: pkg.price,
    startDate, endDate: addMonths(startDate, pkg.months),
    status: 'ny', paid: false, renewToken: crypto.randomBytes(16).toString('hex'),
    renewalOf: renewAd?.id || null, reminderSentAt: null, createdAt: new Date().toISOString(), note: '',
  };
  db.data.ads.push(ad);
  if (renewAd) renewAd.renewedBy = ad.id;
  db.save();

  const payText = ad.payment === 'swish'
    ? `Betala med Swish till ${s.swishNumber} (${s.swishPayee}).\nBelopp: ${ad.price} kr\nMeddelande: Annons ${ad.orderNo}`
    : `Vi skickar en faktura till ${ad.company}, org.nr ${ad.orgNumber}. Betalningsvillkor ${s.invoiceDueDays} dagar.`;
  sendMail({
    to: ad.email,
    subject: `Tack för er beställning – annons #${ad.orderNo}`,
    text: `Hej ${ad.contactName}!\n\nTack för att ni stödjer återuppbyggnaden av ${s.siteName}.\n\nBeställning: #${ad.orderNo}\nFöretag: ${ad.company}\nPeriod: ${ad.packageName}, ${ad.startDate} – ${ad.endDate}\n\n${payText}\n\nAnnonsen publiceras på ${baseUrl()} så snart betalningen är registrerad.\n\nVarma hälsningar\n${s.siteName}`,
  });
  if (s.contactEmail) sendMail({
    to: s.contactEmail,
    subject: `Ny annonsbeställning #${ad.orderNo} – ${ad.company} (${ad.payment})`,
    text: `${ad.company} har beställt ${ad.packageName} för ${ad.price} kr.\nBetalning: ${ad.payment}\nKontakt: ${ad.contactName}, ${ad.email}, ${ad.phone}\n${ad.payment === 'faktura' ? `Org.nr: ${ad.orgNumber}\nFakturaadress: ${ad.invoiceAddress}\nReferens: ${ad.invoiceRef}\n` : ''}\nHantera i admin: ${baseUrl()}/admin`,
  });
  req.session.lastOrder = ad.id;
  res.redirect(303, '/annonsera/tack/' + ad.id);
});

app.get('/annonsera/tack/:id', async (req, res) => {
  const ad = db.data.ads.find((a) => a.id === req.params.id);
  if (!ad || (req.session.lastOrder !== ad.id && !req.session.adminId)) return res.status(404).send(views.notFound());
  const qr = ad.payment === 'swish' && swishDigits() ? await QRCode.toDataURL(swishPayload(ad), { margin: 1, width: 400 }) : null;
  res.send(views.tack(ad, qr));
});

// ---------- Utgående annonser: påminnelse och avpublicering ----------
async function checkAds() {
  const t = views.today();
  const days = Number(db.data.settings.reminderDaysBefore) || 7;
  const limit = new Date(Date.now() + days * 864e5).toISOString().slice(0, 10);
  let changed = false;
  for (const ad of db.data.ads) {
    if (ad.status === 'aktiv' && ad.endDate <= t) { ad.status = 'utgången'; changed = true; }
    if (ad.status === 'aktiv' && !ad.reminderSentAt && !ad.renewedBy && ad.endDate <= limit) {
      await sendReminder(ad); changed = true;
    }
  }
  if (changed) db.save();
}
async function sendReminder(ad) {
  ad.reminderSentAt = new Date().toISOString();
  const s = db.data.settings;
  return sendMail({
        to: ad.email,
        subject: `Er annons hos ${s.siteName} går ut ${views.fmtDate(ad.endDate)}`,
        text: `Hej ${ad.contactName}!\n\nTack för att ${ad.company} har stöttat återuppbyggnaden av ${s.siteName}.\n\nEr annons går ut ${views.fmtDate(ad.endDate)}. Vill ni förlänga? Välj en ny period här – uppgifterna är redan ifyllda:\n${baseUrl()}/annonsera?forlang=${ad.renewToken}\n\nVill ni inte förlänga behöver ni inte göra något; annonsen tas bort automatiskt.\n\nVarma hälsningar\n${s.siteName}`,
  });
}
setInterval(() => checkAds().catch(console.error), 60 * 60 * 1000);
setTimeout(() => checkAds().catch(console.error), 3000);

// ---------- Admin: inloggning ----------
const failed = new Map();
app.get('/admin', (req, res) => {
  if (!req.session.adminId) return res.send(adminLogin(db.data.admins.length === 0));
  res.sendFile(path.join(__dirname, 'admin', 'admin.html'));
});
app.get('/admin/admin.js', requireAdminPage, (req, res) => res.sendFile(path.join(__dirname, 'admin', 'admin.js')));
app.get('/admin/admin.css', (req, res) => res.sendFile(path.join(__dirname, 'admin', 'admin.css')));

app.post('/admin/login', async (req, res) => {
  const ip = req.ip;
  const f = failed.get(ip) || { n: 0, until: 0 };
  if (f.until > Date.now()) return res.status(429).send(adminLogin(false, 'För många försök. Vänta en stund.'));
  const u = db.data.admins.find((a) => a.username.toLowerCase() === str(req.body.username, 80).toLowerCase());
  if (!u || !(await bcrypt.compare(String(req.body.password || ''), u.hash))) {
    f.n++; if (f.n >= 5) { f.until = Date.now() + 10 * 60 * 1000; f.n = 0; } failed.set(ip, f);
    return res.status(401).send(adminLogin(false, 'Fel användarnamn eller lösenord.'));
  }
  failed.delete(ip);
  req.session.regenerate(() => { req.session.adminId = u.id; res.redirect(303, '/admin'); });
});
app.post('/admin/setup', async (req, res) => {
  if (db.data.admins.length) return res.redirect('/admin');
  const username = str(req.body.username, 80), pw = String(req.body.password || '');
  if (!username || pw.length < 10) return res.status(400).send(adminLogin(true, 'Lösenordet måste vara minst 10 tecken.'));
  const u = { id: db.id(), username, hash: await bcrypt.hash(pw, 12) };
  db.data.admins.push(u); db.save();
  req.session.regenerate(() => { req.session.adminId = u.id; res.redirect(303, '/admin'); });
});
app.post('/admin/logout', (req, res) => req.session.destroy(() => res.redirect(303, '/')));

function adminLogin(setup, error) {
  return views.simple(setup ? 'Skapa första administratören' : 'Logga in', `
    ${setup ? '<p>Det finns inga administratörer ännu. Skapa det första kontot.</p>' : ''}
    ${error ? `<div class="notice notice-error">${views.esc(error)}</div>` : ''}
    <form method="post" action="/admin/${setup ? 'setup' : 'login'}" class="login-form">
      <label class="field">Användarnamn<input name="username" required autocomplete="username"></label>
      <label class="field">Lösenord<input name="password" type="password" required minlength="${setup ? 10 : 1}" autocomplete="${setup ? 'new-password' : 'current-password'}"></label>
      <button class="btn" type="submit">${setup ? 'Skapa konto' : 'Logga in'}</button>
    </form>`);
}
function requireAdminPage(req, res, next) { if (!req.session.adminId) return res.redirect('/admin'); next(); }
function requireAdmin(req, res, next) {
  if (!req.session.adminId || !db.data.admins.some((a) => a.id === req.session.adminId)) return res.status(401).json({ error: 'Inte inloggad' });
  if (req.method !== 'GET' && req.get('X-Requested-With') !== 'admin') return res.status(403).json({ error: 'Ogiltig begäran' });
  next();
}

// ---------- Admin-API ----------
const api = express.Router();
api.use(requireAdmin);
const demoLocked = (req, res, next) => DEMO ? res.status(403).json({ error: 'Inte tillgängligt i testversionen.' }) : next();
api.use(['/admins', '/test-mail'], demoLocked);

api.get('/state', (req, res) => {
  const d = db.data;
  res.json({
    me: d.admins.find((a) => a.id === req.session.adminId)?.username,
    admins: d.admins.map(({ id, username }) => ({ id, username })),
    demo: DEMO,
    settings: { ...d.settings, smtp: { ...d.settings.smtp, pass: d.settings.smtp.pass ? '********' : '' } },
    packages: d.packages, sections: d.sections, ads: d.ads, posts: d.posts, gallery: d.gallery, mailLog: d.mailLog.slice(0, 100),
    today: views.today(),
  });
});

const PAGES = ['home', 'annonsera', 'dagbok', 'galleri', 'nkc'];
const ok = (res, extra = {}) => { db.save(); res.json({ ok: true, ...extra }); };
const findOr404 = (list, id, res) => { const x = list.find((i) => i.id === id); if (!x) res.status(404).json({ error: 'Hittades inte' }); return x; };

// Texter
api.post('/sections', upload.single('image'), async (req, res) => {
  const b = req.body; if (!PAGES.includes(b.page)) return res.status(400).json({ error: 'Okänd sida' });
  const max = Math.max(0, ...db.data.sections.filter((s) => s.page === b.page).map((s) => s.order));
  const x = { id: db.id(), page: b.page, heading: str(b.heading, 200), body: str(b.body, 20000), order: max + 1, image: await saveImage(req.file) };
  db.data.sections.push(x); ok(res, { item: x });
});
api.put('/sections/:id', upload.single('image'), async (req, res) => {
  const x = findOr404(db.data.sections, req.params.id, res); if (!x) return;
  x.heading = str(req.body.heading, 200); x.body = str(req.body.body, 20000);
  if (req.body.order !== undefined) x.order = Number(req.body.order) || 0;
  if (req.file) { removeImage(x.image); x.image = await saveImage(req.file); }
  if (req.body.removeImage === '1') { removeImage(x.image); x.image = null; }
  ok(res);
});
api.delete('/sections/:id', (req, res) => {
  const x = findOr404(db.data.sections, req.params.id, res); if (!x) return;
  removeImage(x.image); db.data.sections = db.data.sections.filter((s) => s !== x); ok(res);
});

// Annonspaket
api.post('/packages', (req, res) => {
  const b = req.body;
  const x = { id: db.id(), name: str(b.name, 80), months: Math.max(1, parseInt(b.months) || 1), price: Math.max(0, parseInt(b.price) || 0), description: str(b.description, 300), active: b.active !== false };
  db.data.packages.push(x); ok(res, { item: x });
});
api.put('/packages/:id', (req, res) => {
  const x = findOr404(db.data.packages, req.params.id, res); if (!x) return;
  const b = req.body;
  Object.assign(x, { name: str(b.name, 80), months: Math.max(1, parseInt(b.months) || 1), price: Math.max(0, parseInt(b.price) || 0), description: str(b.description, 300), active: !!b.active });
  ok(res);
});
api.delete('/packages/:id', (req, res) => { db.data.packages = db.data.packages.filter((p) => p.id !== req.params.id); ok(res); });

// Annonser (skapa/redigera manuellt)
function applyAd(x, b) {
  for (const k of ['company', 'contactName', 'email', 'phone', 'website', 'adText', 'orgNumber', 'invoiceAddress', 'invoiceRef', 'note', 'packageName']) if (b[k] !== undefined) x[k] = str(b[k], k === 'note' || k === 'invoiceAddress' ? 1000 : 200);
  if (b.payment) x.payment = b.payment === 'faktura' ? 'faktura' : 'swish';
  if (b.price !== undefined) x.price = Math.max(0, parseInt(b.price) || 0);
  if (isDate(b.startDate)) x.startDate = b.startDate;
  if (isDate(b.endDate)) x.endDate = b.endDate;
  else if (b.months && x.startDate) x.endDate = addMonths(x.startDate, b.months);
  if (b.paid !== undefined) x.paid = b.paid === true || b.paid === 'true' || b.paid === '1';
  if (['ny', 'aktiv', 'utgången', 'avböjd'].includes(b.status)) x.status = b.status;
  if (x.endDate <= x.startDate) return 'Slutdatum måste vara efter startdatum.';
  if (x.status === 'aktiv' && x.endDate <= views.today()) x.status = 'utgången';
  return null;
}
api.post('/ads', upload.single('logo'), async (req, res) => {
  const orderNo = db.data.ads.reduce((m, a) => Math.max(m, a.orderNo || 1000), 1000) + 1;
  const x = { id: db.id(), orderNo, company: '', contactName: '', email: '', phone: '', website: '', adText: '', payment: 'faktura', orgNumber: '', invoiceAddress: '', invoiceRef: '', packageName: 'Manuell', months: null, price: 0, startDate: views.today(), endDate: null, status: 'aktiv', paid: true, renewToken: crypto.randomBytes(16).toString('hex'), renewalOf: null, reminderSentAt: null, createdAt: new Date().toISOString(), note: '', logo: null };
  if (!req.body.endDate && !req.body.months) return res.status(400).json({ error: 'Ange slutdatum eller antal månader.' });
  const err = applyAd(x, req.body); if (err) return res.status(400).json({ error: err });
  if (!x.company) return res.status(400).json({ error: 'Ange företagsnamn.' });
  if (req.file) x.logo = await saveImage(req.file, { logo: true });
  db.data.ads.push(x); ok(res, { item: x });
  checkAds().catch(console.error);
});
api.put('/ads/:id', upload.single('logo'), async (req, res) => {
  const x = findOr404(db.data.ads, req.params.id, res); if (!x) return;
  const before = { endDate: x.endDate };
  const copy = { ...x };
  const err = applyAd(copy, req.body); if (err) return res.status(400).json({ error: err });
  Object.assign(x, copy);
  if (x.endDate !== before.endDate) x.reminderSentAt = null; // ny period -> ny påminnelse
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
  const r = await sendReminder(x); ok(res, { status: r.status });
});
api.get('/ads/:id/swish-qr', async (req, res) => {
  const x = db.data.ads.find((a) => a.id === req.params.id); if (!x) return res.status(404).end();
  res.json({ dataUrl: await QRCode.toDataURL(swishPayload(x), { margin: 1, width: 300 }) });
});

// Dagbok
async function applyPost(x, req) {
  const b = req.body;
  x.title = str(b.title, 200); x.body = str(b.body, 50000);
  x.date = isDate(b.date) ? b.date : x.date || views.today();
  x.published = b.published === '1' || b.published === 'true';
  x.org = b.org === 'nkc' ? 'nkc' : 'hosianna';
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

// Galleri
const galleryUpload = upload.fields([{ name: 'before', maxCount: 1 }, { name: 'after', maxCount: 1 }]);
async function applyGallery(x, req) {
  const b = req.body, f = req.files || {};
  x.title = str(b.title, 200); x.caption = str(b.caption, 500);
  x.date = isDate(b.date) ? b.date : x.date || views.today();
  x.org = b.org === 'nkc' ? 'nkc' : 'hosianna';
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

// Inställningar
api.put('/settings', (req, res) => {
  const b = req.body, s = db.data.settings;
  for (const k of ['siteName', 'tagline', 'swishNumber', 'swishPayee', 'orgNumber', 'contactEmail', 'contactPhone', 'postalAddress', 'baseUrl', 'facebookUrl', 'instagramUrl']) if (b[k] !== undefined) s[k] = str(b[k], 300);
  if (b.invoiceDueDays !== undefined) s.invoiceDueDays = Math.max(0, parseInt(b.invoiceDueDays) || 30);
  if (b.reminderDaysBefore !== undefined) s.reminderDaysBefore = Math.max(1, parseInt(b.reminderDaysBefore) || 7);
  if (b.smtp && !DEMO) {
    s.smtp.host = str(b.smtp.host, 200); s.smtp.port = parseInt(b.smtp.port) || 587; s.smtp.secure = !!b.smtp.secure;
    s.smtp.user = str(b.smtp.user, 200); s.smtp.from = str(b.smtp.from, 200);
    if (b.smtp.pass && b.smtp.pass !== '********') s.smtp.pass = String(b.smtp.pass);
  }
  ok(res);
});
api.post('/test-mail', async (req, res) => {
  const to = str(req.body.to, 160) || db.data.settings.contactEmail;
  const r = await sendMail({ to, subject: 'Testmejl från webbplatsen', text: 'Det här är ett testmejl. E-postinställningarna fungerar!' });
  res.json({ ok: r.status === 'skickat', status: r.status });
});

// Administratörer
api.post('/admins', async (req, res) => {
  const username = str(req.body.username, 80), pw = String(req.body.password || '');
  if (!username || pw.length < 10) return res.status(400).json({ error: 'Användarnamn och lösenord (minst 10 tecken) krävs.' });
  if (db.data.admins.some((a) => a.username.toLowerCase() === username.toLowerCase())) return res.status(400).json({ error: 'Användarnamnet finns redan.' });
  db.data.admins.push({ id: db.id(), username, hash: await bcrypt.hash(pw, 12) }); ok(res);
});
api.put('/admins/me/password', async (req, res) => {
  const me = db.data.admins.find((a) => a.id === req.session.adminId);
  if (!(await bcrypt.compare(String(req.body.current || ''), me.hash))) return res.status(400).json({ error: 'Nuvarande lösenord stämmer inte.' });
  if (String(req.body.password || '').length < 10) return res.status(400).json({ error: 'Nytt lösenord måste vara minst 10 tecken.' });
  me.hash = await bcrypt.hash(String(req.body.password), 12); ok(res);
});
api.delete('/admins/:id', (req, res) => {
  if (req.params.id === req.session.adminId) return res.status(400).json({ error: 'Du kan inte ta bort dig själv.' });
  db.data.admins = db.data.admins.filter((a) => a.id !== req.params.id); ok(res);
});

app.use('/api/admin', api);

app.use((err, req, res, next) => {
  console.error(err);
  if (req.path.startsWith('/api/')) return res.status(err.status || 500).json({ error: err.code === 'LIMIT_FILE_SIZE' ? 'Bilden är för stor (max 20 MB).' : 'Något gick fel.' });
  res.status(500).send(views.simple('Något gick fel', '<p>Försök igen om en stund.</p>'));
});
app.use((req, res) => res.status(404).send(views.notFound()));

seedDemo().catch(console.error).finally(() => app.listen(PORT, () => console.log(`Hosiannaskolan körs på http://localhost:${PORT}`)));
