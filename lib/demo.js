// Demoläge (DEMO=1): fyller en tom databas med exempelinnehåll och ett
// demokonto för admin, så att testare kan klicka runt direkt.
// Inga mejl skickas och känsliga inställningar är låsta i demoläge.
const path = require('path');
const sharp = require('sharp');
const bcrypt = require('bcryptjs');
const db = require('./db');

const DEMO = process.env.DEMO === '1' || process.env.DEMO === 'true';
const DEMO_USER = 'demo';
const DEMO_PASS = 'hosianna-demo';

function scene(label, top, bottom, accent) {
  return Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="900">
    <defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${top}"/><stop offset="1" stop-color="${bottom}"/></linearGradient></defs>
    <rect width="1200" height="900" fill="url(#g)"/>
    <rect x="300" y="380" width="600" height="340" fill="${accent}" opacity=".85"/>
    <polygon points="260,390 600,200 940,390" fill="${accent}"/>
    <rect y="720" width="1200" height="180" fill="#000" opacity=".18"/>
    <text x="600" y="830" font-family="Georgia, serif" font-size="56" fill="#fff" text-anchor="middle">${label}</text>
  </svg>`);
}
function logo(name, bg, fg) {
  return Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="600" height="220">
    <rect width="600" height="220" rx="24" fill="${bg}"/>
    <text x="300" y="135" font-family="Georgia, serif" font-weight="bold" font-size="58" fill="${fg}" text-anchor="middle">${name}</text>
  </svg>`);
}
async function img(svg, ext = 'jpg') {
  const name = db.id() + '.' + ext;
  const s = sharp(svg);
  await (ext === 'png' ? s.png() : s.jpeg({ quality: 80 })).toFile(path.join(db.UPLOAD_DIR, name));
  return '/uploads/' + name;
}
const daysFrom = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

async function seedDemo() {
  if (!DEMO || db.data.demoSeeded) return;
  const d = db.data;
  d.demoSeeded = true;
  if (!d.admins.some((a) => a.email === DEMO_USER)) d.admins.push({ id: db.id(), email: DEMO_USER, name: 'Demo', hash: await bcrypt.hash(DEMO_PASS, 10), role: 'admin', status: 'active', createdAt: new Date().toISOString() });
  if (process.env.RENDER_EXTERNAL_URL) d.settings.baseUrl = process.env.RENDER_EXTERNAL_URL;
  // Swish testnummer (Swish testmiljö) så att testare kan se QR-flödet utan att pengar kan nå någon.
  for (const o of Object.values(d.settings.orgs)) if (!o.swish) o.swish = '123 118 11 89';
  // Påhittade exempelsiffror för insamlingsmätaren i testversionen.
  const demoGoal = { hosianna: [2000000, 412500], nkc: [1500000, 186000] };
  for (const [k, [goal, raised]] of Object.entries(demoGoal)) {
    const o = d.settings.orgs[k];
    if (!o.goal) Object.assign(o, { goal, raised, raisedDate: new Date().toISOString().slice(0, 10) });
  }

  let orderNo = 1000;
  const ad = (company, price, months, start, end, extra = {}) => ({
    id: db.id(), orderNo: ++orderNo, org: 'hosianna', lang: 'sv', company, contactName: 'Demo Kontakt', email: 'demo@example.com', phone: '',
    website: 'example.com', adText: '', payment: 'swish', orgNumber: '', invoiceAddress: '', invoiceRef: '',
    packageName: `${months} mån`, months, price, startDate: start, endDate: end, status: 'aktiv', paid: true,
    renewToken: db.id() + db.id(), renewalOf: null, reminderSentAt: null, createdAt: new Date().toISOString(), note: 'Demoannons', logo: null, ...extra,
  });
  d.ads.push(
    ad('Gnarps Bygg AB', 4500, 12, daysFrom(-30), daysFrom(335), { logo: await img(logo('Gnarps Bygg', '#2f3a24', '#f3efe4'), 'png'), adText: 'Bygg & renovering' }),
    ad('Kustens Måleri', 1000, 2, daysFrom(-10), daysFrom(50), { org: 'nkc', logo: await img(logo('Kustens Måleri', '#f3efe4', '#7a3b1d'), 'png') }),
    ad('Bageriet i Gnarp', 300, 1, daysFrom(-25), daysFrom(5), { adText: 'Nybakat varje morgon' }),
    ad('Nordanstig El', 300, 1, daysFrom(0), daysFrom(31), { org: 'nkc', status: 'ny', paid: false, payment: 'faktura', orgNumber: '556677-8899', invoiceAddress: 'Storgatan 1\n820 40 Gnarp' }),
  );
  d.posts.push(
    { id: db.id(), title: 'Arbetet har börjat', title_en: 'The work has begun', body_en: 'Today we visited the site to see what remains after the fire.\n\nThank you to **everyone** who has already offered to help!', body: 'Idag var vi på plats för att se vad som finns kvar efter branden.\n\nTack till **alla** som redan hört av sig och vill hjälpa till!', image: await img(scene('Rivningen börjar', '#9aa7b3', '#5b5047', '#3b332c')), date: daysFrom(-3), published: true, org: 'hosianna', createdAt: new Date().toISOString() },
    { id: db.id(), title: 'Tack för alla annonsörer', title_en: 'Thank you to all our advertisers', body_en: 'Several companies in Nordanstig have already bought ad space. Every krona goes to the rebuilding.', body: 'Flera företag i Nordanstig har redan köpt annonsplats. Varje krona går till återuppbyggnaden.', image: null, date: daysFrom(-8), published: true, org: 'hosianna', createdAt: new Date().toISOString() },
    { id: db.id(), title: 'NKC samlas i tillfälliga lokaler', title_en: 'NKC meets in temporary premises', body_en: 'Our activities continue in temporary premises for now.', body: 'Verksamheten fortsätter i tillfälliga lokaler tills vidare.', image: await img(scene('NKC', '#3a3934', '#1f1e1b', '#57554d')), date: daysFrom(-5), published: true, org: 'nkc', createdAt: new Date().toISOString() },
  );
  d.gallery.push(
    { id: db.id(), title: 'Huvudbyggnaden', title_en: 'The main building', caption: 'Exempelbilder – byt mot riktiga bilder i admin.', caption_en: 'Sample images – replace them with real photos in admin.', before: await img(scene('Före', '#bcd0de', '#8fa36d', '#c9a27a')), after: await img(scene('Efter', '#8c8c8c', '#4a4038', '#2a2420')), date: daysFrom(-2), org: 'hosianna' },
    { id: db.id(), title: 'Samlingssalen', title_en: 'The assembly hall', caption: '', before: await img(scene('Före', '#d9cdb8', '#a99377', '#7e6a55')), after: null, date: daysFrom(-6), org: 'nkc' },
  );
  db.save();
  console.log(`Demoläge: logga in på /admin med ${DEMO_USER} / ${DEMO_PASS}`);
}

module.exports = { DEMO, DEMO_USER, DEMO_PASS, seedDemo };
