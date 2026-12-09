// E-postutskick. Om SMTP inte är inställt sparas mejlet bara i utskicksloggen
// (syns under Admin → Utskick) så att inget försvinner tyst.
const nodemailer = require('nodemailer');
const db = require('./db');
const { DEMO } = require('./demo');

async function sendMail({ to, subject, text }) {
  const { smtp, siteName } = db.data.settings;
  const entry = { id: db.id(), to, subject, text, at: new Date().toISOString(), status: 'ej skickat (SMTP saknas)' };
  if (DEMO) entry.status = 'ej skickat (demoläge)';
  else if (smtp.host && smtp.from) {
    try {
      const t = nodemailer.createTransport({
        host: smtp.host, port: Number(smtp.port) || 587, secure: !!smtp.secure,
        auth: smtp.user ? { user: smtp.user, pass: smtp.pass } : undefined,
      });
      await t.sendMail({ from: `"${siteName}" <${smtp.from}>`, to, subject, text });
      entry.status = 'skickat';
    } catch (e) {
      entry.status = 'fel: ' + e.message;
    }
  }
  db.data.mailLog.unshift(entry);
  db.data.mailLog = db.data.mailLog.slice(0, 300);
  db.save();
  return entry;
}

module.exports = { sendMail };
