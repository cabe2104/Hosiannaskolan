// Skapar eller återställer huvudadministratören från kommandoraden:
//   node scripts/create-admin.js namn@exempel.se "ett-langt-losenord"
// Körs på servern där data-mappen finns. Det finns ingen öppen registrering på webbplatsen.
const bcrypt = require('bcryptjs');
const db = require('../lib/db');

(async () => {
  const [email, password] = process.argv.slice(2);
  if (!email || !password || password.length < 10) {
    console.error('Användning: node scripts/create-admin.js <e-post> <lösenord, minst 10 tecken>');
    process.exit(1);
  }
  const hash = await bcrypt.hash(password, 12);
  const owner = db.data.admins.find((a) => a.role === 'owner' && a.status === 'active');
  const existing = db.data.admins.find((a) => a.email.toLowerCase() === email.toLowerCase());
  if (owner && owner !== existing) {
    console.error(`Det finns redan en huvudadministratör (${owner.email}). Lägg till fler administratörer i adminpanelen.`);
    process.exit(1);
  }
  if (existing) Object.assign(existing, { hash, role: 'owner', status: 'active' });
  else db.data.admins.push({ id: db.id(), email: email.toLowerCase(), name: '', hash, role: 'owner', status: 'active', createdAt: new Date().toISOString() });
  db.save();
  console.log(`Klart. ${email} är huvudadministratör.`);
})();
