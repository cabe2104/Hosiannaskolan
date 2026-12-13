// Enkel JSON-fil-databas. Räcker gott för en webbplats av den här storleken
// och kräver ingen separat databasserver.
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const DATA_DIR = process.env.DATA_DIR || path.join(__dirname, '..', 'data');
const DB_FILE = path.join(DATA_DIR, 'db.json');
const UPLOAD_DIR = path.join(DATA_DIR, 'uploads');
fs.mkdirSync(UPLOAD_DIR, { recursive: true });

const VERSION = 2;
const id = () => crypto.randomBytes(8).toString('hex');
const ORGS = ['hosianna', 'nkc'];

function seedOrgs() {
  return {
    hosianna: {
      name: 'Hosiannaskolan', website: 'https://www.hosiannaskolan.se/', email: 'info@hosiannaskolan.se', phone: '073-092 31 98',
      address: 'Bergevägen 7a, 829 60 Gnarp', orgNumber: '', swish: '', bankgiro: '', goal: 0, raised: 0, raisedDate: '',
      facebook: 'https://www.facebook.com/profile.php?id=61586333605920', instagram: 'https://www.instagram.com/hosiannaskolan/',
    },
    nkc: {
      name: 'Nordanstigs Kristna Center', website: 'https://www.nkc.be/', email: 'info@nkc.be', phone: '070-284 85 99',
      address: 'Bergevägen 7A, 829 60 Gnarp', orgNumber: '', swish: '', bankgiro: '', goal: 0, raised: 0, raisedDate: '',
      facebook: 'https://www.facebook.com/Nordanstigs-Kristna-Center-110469788975827/', instagram: 'https://www.instagram.com/nordanstigskristnacenter/',
    },
  };
}

function seedSections() {
  const s = (page, order, heading, body, heading_en, body_en) => ({ id: id(), page, order, heading, body, heading_en, body_en, image: null });
  return [
    s('home', 1, 'Tillsammans bygger vi upp igen',
      'Den 30 november 2026 brann byggnaden på Bergevägen i Gnarp ned till grunden. Där fanns Hosiannaskolan med grundskola F–9, fritidshem och förskola, och Nordanstigs Kristna Center med kyrka, café, konferens och musikstudio.\n\nHär i dagboken följer du arbetet med att bygga upp igen, steg för steg.',
      'Together we rebuild',
      'On 30 November 2026, the building on Bergevägen in Gnarp burned to the ground. It housed Hosiannaskolan, with its school for grades F–9, after-school centre and preschool, and Nordanstigs Kristna Center with its church, café, conference rooms and music studio.\n\nFollow the work of rebuilding, step by step, here in our diary.'),
    s('info', 1, 'Vad hände?',
      'Natten till den 30 november 2026 brann huset på Bergevägen i Gnarp ned till grunden. Där fanns Hosiannaskolan med förskola, skola och fritids, och Nordanstigs Kristna Center med kyrka, café och musikstudio. Nästan allt som fanns i huset gick förlorat.',
      'What happened?',
      'On the night of 30 November 2026, the building on Bergevägen in Gnarp burned to the ground. It housed Hosiannaskolan with its preschool, school and after-school centre, and Nordanstigs Kristna Center with its church, café and music studio. Almost everything in the building was lost.'),
    s('info', 2, 'Vad behövs?',
      'Nya lokaler för barnen och församlingen, men också allt som fanns i dem: läromedel, möbler, datorer, instrument, ljudutrustning och köksutrustning till caféet.',
      'What is needed?',
      'New premises for the children and the congregation, and everything that was in them: teaching materials, furniture, computers, instruments, sound equipment and kitchen equipment for the café.'),
    s('info', 3, 'Så kan du hjälpa',
      '**Ge en gåva** med Swish eller bankgiro till skolan, kyrkan eller båda.\n**Köp en annonsplats** om du har ett företag.\n**Dela sidan** med vänner och kollegor. Det hjälper också!',
      'How you can help',
      '**Give a gift** by Swish or bank giro to the school, the church or both.\n**Buy an advertising space** if you run a business.\n**Share this page** with friends and colleagues. That helps too!'),
    s('gava', 1, 'Ge en gåva',
      'Varje gåva, stor som liten, hjälper oss att bygga upp igen. Välj vem du vill stödja och hur mycket du vill ge. Du får en Swish-kod som du skannar med mobilen, eller så betalar du till bankgiro.\n\nVill du stötta både skolan och kyrkan? Ge en gåva till var och en.',
      'Give a gift',
      'Every gift, large or small, helps us rebuild. Choose who you want to support and how much you want to give. You get a Swish code to scan with your phone, or you can pay by bank giro.\n\nWant to support both the school and the church? Give a gift to each of them.'),
    s('annonser', 1, 'Annonsera och stöd återuppbyggnaden',
      'Köp en annonsplats och visa att ert företag står bakom återuppbyggnaden. Er annons visas i bildspelet på startsidan under hela perioden. Ni väljer själva om ert stöd ska gå till Hosiannaskolan eller Nordanstigs Kristna Center.',
      'Advertise and support the rebuilding',
      'Buy an advertising space and show that your company supports the rebuilding. Your ad is shown in the slideshow on the front page for the whole period. You choose whether your support goes to Hosiannaskolan or Nordanstigs Kristna Center.'),
    s('annonser', 2, 'Så går det till',
      '**1.** Välj period och vilken organisation ni vill stödja.\n**2.** Fyll i era uppgifter och ladda upp er logotyp.\n**3.** Betala med Swish eller få en faktura (företag).\n**4.** Annonsen publiceras när betalningen är registrerad. Innan perioden tar slut mejlar vi och frågar om ni vill förlänga.',
      'How it works',
      '**1.** Choose a period and which organisation you want to support.\n**2.** Fill in your details and upload your logo.\n**3.** Pay by Swish or receive an invoice (companies).\n**4.** The ad is published once payment is registered. Before the period ends we will email you to ask if you want to extend it.'),
    s('galleri', 1, 'Före och efter',
      'Så såg det ut, så ser det ut nu – och så småningom: så blev det.',
      'Before and after',
      'How it was, how it is now – and, in time, how it turned out.'),
    s('hosianna', 1, 'Hjälp oss bygga upp Hosiannaskolan',
      'Den 30 november 2026 brann byggnaden där vår grundskola (F–9), vårt fritidshem och vår förskola låg ned till grunden. På en kväll förlorade våra barn och elever en viktig del av sin vardag. Här lärde de sig nya saker, lekte, träffade sina vänner och växte tillsammans.\n\nNu behöver vi bygga upp skolans verksamhet igen och skapa en trygg plats där barnen kan leka, lära och umgås. Vi behöver också ersätta läromedel, skolmaterial och utrustning som gick förlorade i branden.\n\nMånga har hört av sig och frågat hur de kan hjälpa till. Det betyder mycket för oss. Varje gåva, stor som liten, hjälper oss att ge våra barn och elever en plats där de kan fortsätta lära och utvecklas tillsammans.\n\nTack för varje gåva och för att du delar insamlingen vidare.',
      'Help us rebuild Hosiannaskolan',
      'On 30 November 2026, the building that housed our school (grades F–9), our after-school centre and our preschool burned to the ground. In a single evening our children and pupils lost an important part of their everyday lives. This is where they learned new things, played, met their friends and grew together.\n\nNow we need to rebuild the school and create a safe place where the children can play, learn and spend time together. We also need to replace teaching materials, school supplies and equipment that were lost in the fire.\n\nMany people have asked how they can help. That means a great deal to us. Every gift, large or small, helps us give our children and pupils a place where they can keep learning and growing together.\n\nThank you for every gift, and for sharing this fundraiser.'),
    s('hosianna', 2, 'Om Hosiannaskolan',
      'Hosiannaskolan i Gnarp är en friskola med kristen profil för förskoleklass till årskurs 9, med fritidshem och förskola. Skolan startade 1996. Hos oss är trygghet, allas lika värde och små elevgrupper viktiga, och varje elev ska få växa som person.',
      'About Hosiannaskolan',
      'Hosiannaskolan in Gnarp is an independent Christian school for pupils from preschool class to grade 9, with an after-school centre and a preschool. The school was founded in 1996. We value safety, the equal worth of every person and small class sizes, and we want every pupil to grow as a person.'),
    s('nkc', 1, 'Hjälp oss bygga upp Nordanstigs Kristna Center',
      'Den 30 november 2026 brann vår kyrka, vår grundskola F–9, fritids och förskola ned till grunden. I byggnaden fanns också vårt stora nybyggda café, färdigställt 2026, på över 200 kvadratmeter med tillhörande konferensdel, samt en fullt utrustad musikstudio. I branden förlorade vi även allt material som vi samlat på oss för det internationella ungdomslägret Acts Camp sedan starten 2008, och mycket, mycket mer.\n\nFör många barn, unga och vuxna var Nordanstigs Kristna Center en plats där vi var tillsammans, blev utrustade och blev fyllda med tro, hopp och kärlek.',
      'Help us rebuild Nordanstigs Kristna Center',
      'On 30 November 2026, our church, our school for grades F–9, after-school centre and preschool burned to the ground. The building also housed our large new café of more than 200 square metres, completed in 2026, with its conference area, and a fully equipped music studio. In the fire we also lost all the material we had gathered for the international youth camp Acts Camp since it began in 2008, and much, much more.\n\nFor many children, young people and adults, Nordanstigs Kristna Center was a place where we came together, were equipped and were filled with faith, hope and love.'),
    s('nkc', 2, 'En kyrka för alla generationer',
      'Vår kyrka är mer än sina väggar. Vi är fortfarande en församling och vår gemenskap består. Nu behöver vi bygga upp igen för att kunna fortsätta mötas, välkomna nya människor och bedriva vår verksamhet.\n\nMånga har hört av sig och frågat hur de kan hjälpa till. Det betyder mycket för oss. Gåvorna hjälper oss att bygga upp verksamheten igen och ge församlingen ett hem där vi kan fortsätta skapa mötesplatser för alla generationer.\n\nAlla gåvor, stora som små, har stor betydelse. Hjälp oss att tillsammans bygga upp något nytt!',
      'A church for all generations',
      'Our church is more than its walls. We are still a congregation and our fellowship remains. Now we need to rebuild so that we can keep meeting, welcome new people and continue our work.\n\nMany people have asked how they can help. That means a great deal to us. Your gifts help us rebuild and give the congregation a home where we can keep creating meeting places for all generations.\n\nEvery gift, large or small, matters. Help us build something new together!'),
  ];
}

function seedPackages() {
  return [
    { id: id(), name: '1 månad', name_en: '1 month', months: 1, price: 300, description: 'Er annons i bildspelet på startsidan i en månad.', description_en: 'Your ad in the front-page slideshow for one month.', active: true },
    { id: id(), name: '2 månader', name_en: '2 months', months: 2, price: 1000, description: 'Framträdande placering i två månader.', description_en: 'Prominent placement for two months.', active: true },
    { id: id(), name: '6 månader', name_en: '6 months', months: 6, price: 2500, description: 'Synlighet under hela byggstarten.', description_en: 'Visibility throughout the start of construction.', active: true },
    { id: id(), name: '12 månader', name_en: '12 months', months: 12, price: 4500, description: 'Huvudsponsor – ett helt år med oss.', description_en: 'Main sponsor – a whole year with us.', active: true },
  ];
}

// Startbildspelet med bilder från branden. Bilderna ligger i public/img/brand
// och kan bytas, tas bort och kompletteras i adminpanelen.
function seedHeroSlides() {
  const caps = [
    ['Branden natten till den 30 november 2026', 'The fire on the night of 30 November 2026'],
    ['Räddningstjänsten kämpade under natten', 'Firefighters worked through the night'],
    ['Byggnaden brann ned till grunden', 'The building burned to the ground'],
    ['Det som finns kvar efter branden', 'What remains after the fire'],
    ['Morgonen efter branden', 'The morning after the fire'],
    ['Nu börjar arbetet med att bygga upp igen', 'Now the work of rebuilding begins'],
  ];
  return caps.map(([caption, caption_en], i) => ({ id: id(), image: `/img/brand/brand-${i + 1}.jpg`, caption, caption_en, order: i + 1 }));
}

// Standardmallen för påminnelsemejlet. {fält} byts mot uppgifter från respektive annons.
function seedMailTemplates() {
  return {
    reminder: {
      subject: 'Er annons går ut {slutdatum}',
      body: 'Hej {kontaktperson}!\n\nTack för att {företag} har stöttat återuppbyggnaden av {organisation}.\n\nEr annons ({paket}) går ut {slutdatum}, om {dagar_kvar} dagar. Vill ni förlänga samma period kostar det {förnyelsepris}. Ni kan också välja en annan period:\n{prisalternativ}\n\nFörläng här – era uppgifter och er logotyp är redan ifyllda:\n{förnyelselänk}\n\nVill ni inte förlänga behöver ni inte göra något. Annonsen tas bort automatiskt.\n\nVarma hälsningar\n{organisation}',
      subject_en: 'Your ad expires on {slutdatum}',
      body_en: 'Hello {kontaktperson},\n\nThank you for {företag}\'s support for the rebuilding of {organisation}.\n\nYour ad ({paket}) expires on {slutdatum}, in {dagar_kvar} days. Extending the same period costs {förnyelsepris}. You can also choose another period:\n{prisalternativ}\n\nExtend here – your details and logo are already filled in:\n{förnyelselänk}\n\nIf you do not want to extend, you do not need to do anything. The ad is removed automatically.\n\nKind regards\n{organisation}',
    },
  };
}

// Två bild- eller videoplatser på startsidan: a efter texten under bildspelet, b efter insamlingen.
function seedHomeMedia() {
  return {
    a: { type: 'image', src: '/img/brand/brand-6.jpg', caption: 'Nu börjar arbetet med att bygga upp igen', caption_en: 'Now the work of rebuilding begins', autoplay: false },
    b: { type: 'image', src: '/img/brand/brand-4.jpg', caption: 'Det som finns kvar efter branden', caption_en: 'What remains after the fire', autoplay: false },
  };
}

function seed() {
  return {
    version: VERSION,
    heroSlides: seedHeroSlides(),
    homeMedia: seedHomeMedia(),
    mailTemplates: seedMailTemplates(),
    admins: [],
    settings: {
      siteName: 'Vi bygger upp igen', siteName_en: 'We rebuild together',
      tagline: 'Hosiannaskolan och Nordanstigs Kristna Center efter branden i Gnarp',
      tagline_en: 'Hosiannaskolan and Nordanstigs Kristna Center after the fire in Gnarp',
      baseUrl: 'http://localhost:3000', notifyEmail: '', enDomains: '',
      invoiceDueDays: 30, reminderDaysBefore: 7, slideSeconds: 5,
      smtp: { host: '', port: 587, secure: false, user: '', pass: '', from: '' },
      orgs: seedOrgs(),
    },
    packages: seedPackages(),
    sections: seedSections(),
    ads: [], posts: [], gallery: [], mailLog: [],
  };
}

// Uppgradera en databas från version 1 (en organisation, användarnamn) till version 2.
function migrate(d) {
  const fresh = seed();
  if ((d.version || 1) < 2) {
    const old = d.settings || {};
    d.admins = (d.admins || []).map((a, i) => ({
      id: a.id, email: a.email || a.username, name: a.name || '', hash: a.hash,
      role: i === 0 ? 'owner' : 'admin', status: 'active', createdAt: a.createdAt || new Date().toISOString(),
    }));
    d.settings = { ...fresh.settings, baseUrl: old.baseUrl || fresh.settings.baseUrl, smtp: { ...fresh.settings.smtp, ...(old.smtp || {}) },
      invoiceDueDays: old.invoiceDueDays ?? 30, reminderDaysBefore: old.reminderDaysBefore ?? 7 };
    if (old.swishNumber && !/^123 ?456/.test(old.swishNumber)) d.settings.orgs.hosianna.swish = old.swishNumber;
    d.sections = fresh.sections;
    d.packages = (d.packages || []).map((p) => ({ name_en: '', description_en: '', ...p }));
    for (const a of d.ads || []) a.org = a.org || 'hosianna';
    for (const x of [...(d.posts || []), ...(d.gallery || [])]) if (x.org !== 'nkc') x.org = 'hosianna';
    d.version = 2;
  }
  for (const k of Object.keys(fresh)) if (d[k] === undefined) d[k] = fresh[k];
  d.settings = { ...fresh.settings, ...d.settings, smtp: { ...fresh.settings.smtp, ...d.settings.smtp } };
  for (const o of ORGS) d.settings.orgs[o] = { ...fresh.settings.orgs[o], ...(d.settings.orgs?.[o] || {}) };
  // Nya sidor (t.ex. Ge en gåva och rutorna på startsidan) får sina förslagstexter.
  const pages = new Set(d.sections.map((x) => x.page));
  for (const x of fresh.sections) if (!pages.has(x.page)) d.sections.push(x);
  return d;
}

let data;
function load() {
  data = fs.existsSync(DB_FILE) ? migrate(JSON.parse(fs.readFileSync(DB_FILE, 'utf8'))) : seed();
  save();
}
function save() {
  const tmp = DB_FILE + '.tmp';
  fs.writeFileSync(tmp, JSON.stringify(data, null, 2));
  fs.renameSync(tmp, DB_FILE);
}
load();

module.exports = { get data() { return data; }, seedMailTemplates, save, id, UPLOAD_DIR, DATA_DIR, ORGS };
