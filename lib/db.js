// Enkel JSON-fil-databas. Räcker gott för en webbplats av den här storleken
// och kräver ingen separat databasserver.
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const DATA_DIR = process.env.DATA_DIR || path.join(__dirname, '..', 'data');
const DB_FILE = path.join(DATA_DIR, 'db.json');
const UPLOAD_DIR = path.join(DATA_DIR, 'uploads');
fs.mkdirSync(UPLOAD_DIR, { recursive: true });

const id = () => crypto.randomBytes(8).toString('hex');

function seed() {
  const s = (page, heading, body, order) => ({ id: id(), page, heading, body, order });
  return {
    admins: [],
    settings: {
      siteName: 'Hosiannaskolan',
      tagline: 'Tillsammans bygger vi upp skolan igen',
      swishNumber: '123 456 78 90',
      swishPayee: 'Hosiannaskolan',
      orgNumber: '',
      contactEmail: 'info@example.se',
      contactPhone: '',
      postalAddress: 'Gnarp',
      invoiceDueDays: 30,
      reminderDaysBefore: 7,
      baseUrl: 'http://localhost:3000',
      facebookUrl: '',
      instagramUrl: '',
      smtp: { host: '', port: 587, secure: false, user: '', pass: '', from: '' },
    },
    packages: [
      { id: id(), name: '1 månad', months: 1, price: 300, description: 'Er logotyp och länk på startsidan i en månad.', active: true },
      { id: id(), name: '2 månader', months: 2, price: 1000, description: 'Framträdande placering på startsidan i två månader.', active: true },
      { id: id(), name: '6 månader', months: 6, price: 2500, description: 'Synlighet under hela byggstarten.', active: true },
      { id: id(), name: '12 månader', months: 12, price: 4500, description: 'Huvudsponsor – ett helt år med oss.', active: true },
    ],
    sections: [
      s('home', 'Hosiannaskolan brann ner till grunden', 'Hosiannaskolan i Gnarp har brunnit ner till grunden. Lokalerna och allt som fanns i dem är borta.\n\nNu börjar arbetet med att bygga nytt. Varje bidrag hjälper oss en bit på vägen.\n\n(Den här texten kan redigeras under Admin → Texter.)', 1),
      s('home', 'Så kan ditt företag hjälpa till', 'Genom att köpa en annonsplats här på sidan stödjer ni återuppbyggnaden – och syns för alla som följer arbetet.', 2),
      s('annonsera', 'Annonsera och stöd återuppbyggnaden', 'Välj hur länge er annons ska synas. Hela beloppet går till arbetet med att bygga upp skolan igen. Ni betalar med Swish eller mot faktura (företag).', 1),
      s('dagbok', 'Dagbok', 'Följ arbetet från brand till nybygge – steg för steg.', 1),
      s('galleri', 'Galleri – före och efter', 'Så såg det ut, så ser det ut nu – och så småningom: så blev det.', 1),
      s('nkc', 'Nordanstigs Kristna Center', 'Nordanstigs Kristna Center hade också sina lokaler i byggnaden som brann ned. Här berättar vi om verksamheten och hur ni kan stötta den.', 1),
    ],
    ads: [],
    posts: [],
    gallery: [],
    mailLog: [],
  };
}

let data;
function load() {
  if (fs.existsSync(DB_FILE)) {
    data = JSON.parse(fs.readFileSync(DB_FILE, 'utf8'));
    const fresh = seed();
    for (const k of Object.keys(fresh)) if (data[k] === undefined) data[k] = fresh[k];
    data.settings = { ...fresh.settings, ...data.settings, smtp: { ...fresh.settings.smtp, ...(data.settings.smtp || {}) } };
  } else {
    data = seed();
    save();
  }
}
function save() {
  const tmp = DB_FILE + '.tmp';
  fs.writeFileSync(tmp, JSON.stringify(data, null, 2));
  fs.renameSync(tmp, DB_FILE);
}
load();

module.exports = { get data() { return data; }, save, id, UPLOAD_DIR, DATA_DIR };
