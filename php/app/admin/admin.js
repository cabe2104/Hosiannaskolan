// Adminpanel – hämtar allt från /api/admin/state och renderar flikar.
const $ = (s, el = document) => el.querySelector(s);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const kr = (n) => Number(n || 0).toLocaleString('sv-SE') + ' kr';
const PAGE_NAMES = { home: 'Startsidan (Dagbok)', info: 'Startsidan – de tre rutorna', gava: 'Ge en gåva', annonser: 'Annonser', sponsorer: 'Sponsorer', galleri: 'Galleri', hosianna: 'Hosiannaskolan', nkc: 'Nordanstigs Kristna Center' };
const ORG_NAMES = { hosianna: 'Hosiannaskolan', nkc: 'Nordanstigs Kristna Center' };
const ORG_OPTS = [['hosianna', 'Hosiannaskolan'], ['nkc', 'Nordanstigs Kristna Center']];
// Galleribilder kan höra till båda, eftersom skolan och kyrkan har samma byggnad.
const GALLERY_ORG_OPTS = [['both', 'Båda'], ...ORG_OPTS];
const isOwner = () => S.me.role === 'owner';
const TIER_NAMES = { bas: 'Baspaket', mellan: 'Mellanpaket', stor: 'Stora paketet', none: 'Inget paket' };
const TIER_ORDER = ['bas', 'mellan', 'stor'];
const TIER_OPTS = [['bas', 'Baspaket – bara företagsnamnet på sidan Sponsorer'], ['mellan', 'Mellanpaket – loggan på sidan Sponsorer'], ['stor', 'Stora paketet – loggan på sidan Sponsorer och i bildspelet på startsidan, med länkar']];
const tierOf = (a) => (a.tier === 'none' ? 'none' : TIER_ORDER.includes(a.tier) ? a.tier : 'stor');
// Manuella annonser kan sakna paket.
const AD_TIER_OPTS = [['none', 'Inget paket'], ...TIER_OPTS];
const HEART = '<span class="heart-tag" title="Flergångsstödjare">♥</span>';
// Samma företag = samma organisationsnummer. Hjärtat kommer vid andra betalda beställningen.
const orgKey = (n) => { const d = String(n || '').replace(/\D/g, ''); return d.length === 12 ? d.slice(2) : d; };
function companyAds(a) { const k = orgKey(a.orgNumber); return k.length >= 6 ? S.ads.filter((x) => orgKey(x.orgNumber) === k && x.status !== 'avböjd') : [a]; }
// Ett hjärta per betald beställning efter den första (tio beställningar = nio hjärtan).
function heartCount(a) { const all = companyAds(a); return all.some((x) => x.recurring) ? Math.max(0, all.filter((x) => x.paid).length - 1) : 0; }
const hasHeart = (a) => heartCount(a) > 0;
function orderOfCompany(a) {
  const all = companyAds(a).slice().sort((x, y) => String(x.createdAt).localeCompare(String(y.createdAt)));
  return all.length > 1 ? ` · beställning ${all.findIndex((x) => x.id === a.id) + 1} av ${all.length} från org.nr ${esc(a.orgNumber)}` : '';
}
// Engelska fält läggs i en hopfällbar ruta i formulären.
const EN_OPEN = { type: 'html', html: '<details class="en-fields"><summary>English – engelsk översättning (valfritt, annars visas svenskan)</summary>' };
const EN_CLOSE = { type: 'html', html: '</details>' };
let S = null;
let tab = location.hash.slice(1) || 'ads';
let adFilter = 'aktuella';
let lastTab = null;
let search = ''; // sökrutan under Annonser och Givare (referens, namn, e-post eller belopp)
// Referensen som står i beställningen, i Swish-meddelandet, på bankgiro och på fakturan.
const ref = (no) => (no ? 'branden ' + String(no).padStart(4, '0') : 'branden');
function matches(x, fields) {
  const q = search.trim().toLowerCase().replace(/^branden\s*/, '');
  if (!q) return true;
  const n = q.replace(/\s/g, '');
  if (/^\d+$/.test(n) && (Number(n) === Number(x.orderNo) || String(x.price ?? x.amount ?? '') === n)) return true;
  return fields.some((f) => String(x[f] || '').toLowerCase().includes(q));
}
function searchBox(placeholder) {
  return `<div class="search-row"><input type="search" id="search" value="${esc(search)}" placeholder="${esc(placeholder)}" aria-label="Sök"></div>`;
}
function bindSearch(render) {
  const el = $('#search');
  el.oninput = () => { search = el.value; const pos = el.selectionStart; render(); const n = $('#search'); n.focus(); n.setSelectionRange(pos, pos); };
}

// PUT och DELETE skickas som POST med ett huvud: PHP läser bara uppladdade filer i POST.
async function api(method, url, body) {
  const opts = { method: method === 'GET' ? 'GET' : 'POST', headers: { 'X-Requested-With': 'admin' } };
  if (method === 'PUT' || method === 'DELETE') opts.headers['X-HTTP-Method-Override'] = method;
  if (body instanceof FormData) opts.body = body;
  else if (body) { opts.body = JSON.stringify(body); opts.headers['Content-Type'] = 'application/json'; }
  const r = await fetch('/api/admin' + url, opts);
  if (r.status === 401) { location.href = '/admin'; throw new Error('Inte inloggad'); }
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(j.error || 'Något gick fel');
  return j;
}
function toast(msg) { const t = $('#toast'); t.textContent = msg; t.classList.add('show'); clearTimeout(t._h); t._h = setTimeout(() => t.classList.remove('show'), 2600); }
async function load() { S = await api('GET', '/state'); $('#me').textContent = S.me.email + (isOwner() ? ' · huvudadministratör' : ''); render(); }

// ---------- Dialog med formulär ----------
// fields: [{name,label,type,value,options,help,required,accept,current}]
function openForm({ title, fields, submit, submitLabel = 'Spara', json = false }) {
  const dlg = $('#dlg'), form = $('#dlg-form');
  form.innerHTML = `<h2>${esc(title)}</h2>${fields.map(fieldHtml).join('')}
    <p class="err"></p>
    <div class="dlg-actions"><button type="button" class="btn btn-ghost btn-sm" value="cancel">Avbryt</button><button class="btn btn-sm" type="submit">${esc(submitLabel)}</button></div>`;
  form.querySelector('[value=cancel]').onclick = () => dlg.close();
  form.onsubmit = async (e) => {
    e.preventDefault();
    const btn = form.querySelector('[type=submit]'); btn.disabled = true;
    try {
      let data;
      if (json) {
        data = {};
        for (const f of fields) {
          const el = form.elements[f.name]; if (!el) continue;
          data[f.name] = f.type === 'checkbox' ? el.checked : el.value;
        }
      } else {
        data = new FormData(form);
        for (const f of fields) if (f.type === 'checkbox') data.set(f.name, form.elements[f.name].checked ? '1' : '0');
      }
      await submit(data);
      dlg.close(); await load();
    } catch (err) { form.querySelector('.err').textContent = err.message; }
    finally { btn.disabled = false; }
  };
  dlg.showModal();
  form.querySelector('input:not([type=hidden]),textarea,select')?.focus();
}
function fieldHtml(f) {
  const req = f.required ? 'required' : '';
  const help = f.help ? `<small>${esc(f.help)}</small>` : '';
  if (f.type === 'html') return f.html;
  if (f.type === 'checkbox') return `<label class="check"><input type="checkbox" name="${f.name}" ${f.value ? 'checked' : ''}> ${esc(f.label)}</label>`;
  if (f.type === 'textarea') return `<label class="field">${esc(f.label)}<textarea name="${f.name}" rows="${f.rows || 8}" ${req}>${esc(f.value)}</textarea>${help}</label>`;
  if (f.type === 'select') return `<label class="field">${esc(f.label)}<select name="${f.name}">${f.options.map(([v, l]) => `<option value="${esc(v)}" ${v === f.value ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>${help}</label>`;
  if (f.type === 'file') return `<label class="field">${esc(f.label)}${f.current ? `<span class="current"><img src="${esc(f.current)}" class="thumb"> Nuvarande bild ${f.removeName ? `<label class="check" style="margin:0"><input type="checkbox" name="${f.removeName}" value="1"> ta bort</label>` : ''}</span>` : ''}<input type="file" name="${f.name}" accept="${f.accept || 'image/*'}"${f.multiple ? ' multiple' : ''}${f.required ? ' required' : ''}>${help}</label>`;
  return `<label class="field">${esc(f.label)}<input type="${f.type || 'text'}" name="${f.name}" value="${esc(f.value)}" ${req} ${f.min !== undefined ? `min="${f.min}"` : ''} ${f.step ? `step="${f.step}"` : ''}>${help}</label>`;
}
const confirmDel = (what) => confirm(`Ta bort ${what}? Det går inte att ångra.`);

// ---------- Flikar ----------
document.querySelectorAll('.tabs button').forEach((b) => b.addEventListener('click', () => { tab = b.dataset.tab; location.hash = tab; render(); }));
window.addEventListener('hashchange', () => { tab = location.hash.slice(1) || 'ads'; render(); });

function render() {
  document.querySelectorAll('.tabs button').forEach((b) => b.setAttribute('aria-selected', b.dataset.tab === tab));
  const n = S.ads.filter((a) => a.status === 'ny').length;
  const badge = $('#badge-new'); badge.hidden = !n; badge.textContent = n;
  const g = (S.gifts || []).filter((x) => x.status === 'väntar').length;
  const gb = $('#badge-gifts'); if (gb) { gb.hidden = !g; gb.textContent = g; }
  if (tab !== lastTab) { search = ''; lastTab = tab; }
  ({ ads: renderAds, posts: renderPosts, hero: renderHero, gallery: renderGallery, sections: renderSections, packages: renderPackages, mail: renderMail, gifts: renderGifts, orgs: renderOrgs, users: renderUsers, settings: renderSettings, stats: renderStats, help: renderHelp }[tab] || renderAds)();
}

// ---------- Instruktioner överst på flikarna Annonser och Givare ----------
// Rutan går att fälla ihop. Valet sparas i webbläsaren.
const HOWTO = {
  ads: [
    ['Publicera en annons när betalningen har kommit', `<ol>
      <li>Titta i banken eller Swish efter meddelandet, till exempel <strong>branden 0012</strong>.</li>
      <li>Skriv <strong>0012</strong> i sökrutan nedan.</li>
      <li>Kontrollera att beloppet stämmer.</li>
      <li>Klicka <em>Betald – publicera</em>. Annonsen syns direkt på webbplatsen.</li></ol>`],
    ['Faktura', `<ol>
      <li>Vid varje beställning mejlas företagsnamn, org.nr, kontaktuppgifter och beställningsnr (t.ex. <strong>branden 0012</strong>) till ekonomi (adressen står under <a href="#settings">Inställningar</a>).</li>
      <li>Ekonomi skapar och skickar fakturan i bokföringssystemet. Beställningsnumret används bara för att koppla betalningen till rätt annons och behöver inte stå på fakturan.</li>
      <li>När pengarna har kommit klickar du <em>Betald – publicera</em>.</li></ol>`],
    ['Ändra logga, text eller länkar', `<ol>
      <li>Klicka <em>Redigera</em> på annonsen.</li>
      <li>Ändra det som ska ändras. Ny logga laddar du upp under <em>Logotyp</em>.</li>
      <li>Klicka <em>Spara</em>.</li></ol>`],
    ['Ta ner en annons', `<ol>
      <li>Klicka <em>Redigera</em>.</li>
      <li>Välj status <em>Avslutad</em> och klicka <em>Spara</em>. Annonsen finns kvar under <em>Avslutade</em> men syns inte på webbplatsen.</li></ol>
      <p>Vill ni inte ta emot en beställning väljer du <em>Avböjd</em>. <em>Ta bort</em> raderar annonsen helt.</p>`],
    ['Lägga till ett företag som betalat på annat sätt', `<ol>
      <li>Klicka <em>+ Lägg till annons manuellt</em>.</li>
      <li>Fyll i företag, paket och belopp. Ladda upp loggan för mellan- och stora paketet.</li>
      <li>Låt status vara <em>Aktiv</em> och <em>Betald</em> vara ikryssad. Klicka <em>Spara</em>.</li></ol>`],
    ['Flergångsstödjare (♥)', `<p>Sex månader efter publiceringen får de automatiskt ett mejl där de själva väljer belopp för nästa stöd. Sedan kommer ett nytt mejl var sjätte månad, tills de har stöttat igen. Under <em>Start</em> ser du status: <em>Stödmejl skickat</em> (grön), <em>Stödmejl misslyckades</em> (röd, sidan försöker igen nästa dygn) eller <em>ej skickat än</em>, och när nästa mejl går. Vill du skicka mejlet tidigare klickar du <em>Skicka stödmejl nu</em>.</p>`],
  ],
  gifts: [
    ['Visa en givare på sidan Sponsorer', `<ol>
      <li>Givaren har fått ett eget nummer, till exempel <strong>branden 0013</strong>. Du får ett mejl när någon vill synas.</li>
      <li>Titta i banken eller Swish efter <strong>branden 0013</strong>.</li>
      <li>Skriv <strong>0013</strong> i sökrutan nedan.</li>
      <li>Klicka <em>Gåvan har kommit – visa</em>. Namnet syns direkt på sidan Sponsorer. Beloppet visas inte.</li></ol>`],
    ['Om gåvan aldrig kommer', `<p>Klicka <em>Ta bort</em>. Givaren syns aldrig på webbplatsen förrän du har klickat <em>Gåvan har kommit – visa</em>.</p>`],
    ['Ändra eller dölja ett namn', `<p>Klicka <em>Ändra namn</em> om givaren vill stå på ett annat sätt, till exempel <em>Familjen Andersson</em>. Vill någon inte längre synas klickar du <em>Dölj</em>.</p>`],
    ['Lägga till någon som gett på annat sätt', `<p>Klicka <em>+ Lägg till givare</em>, fyll i namnet och klicka <em>Lägg till</em>. Namnet syns direkt.</p>`],
    ['Givare som inte vill synas', `<p>De står som <em>Vill inte synas</em>. Du behöver inte göra något med dem, men du ser deras e-post och nummer om du behöver kontakta dem.</p>`],
    ['Månadsgivare', `<p>Den som kryssat i <em>Jag vill bli månadsgivare</em> får ett mejl en gång i månaden med en länk tillbaka till Ge en gåva. De kan själva avsluta via en länk i mejlet. Du kan också klicka <em>Avsluta månadsmejl</em>.</p>`],
  ],
};
function howto(key) {
  const open = localStorage.getItem('howto-' + key) !== 'closed';
  return `<details class="howto" data-howto="${key}"${open ? ' open' : ''}><summary>Så gör du</summary>
    <div class="howto-grid">${HOWTO[key].map(([t, h]) => `<div class="howto-item"><h3>${esc(t)}</h3>${h}</div>`).join('')}</div></details>`;
}
function bindHowto() {
  const d = document.querySelector('details.howto');
  if (d) d.addEventListener('toggle', () => localStorage.setItem('howto-' + d.dataset.howto, d.open ? 'open' : 'closed'));
}

// ---------- Annonser ----------
// Nästa stödmejl till en flergångsstödjare: x månader efter startdatum, sedan efter förra mejlet.
function addMonths(iso, m) { const d = new Date(iso + 'T12:00:00'); const day = d.getDate(); d.setDate(1); d.setMonth(d.getMonth() + m); d.setDate(Math.min(day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate())); return d.toISOString().slice(0, 10); }
function nextStod(a) { if (!a.recurring || !a.startDate || a.renewedBy) return null; return addMonths(a.recurringSentAt ? a.recurringSentAt.slice(0, 10) : a.startDate, S.settings.recurringMonths || 6); }
const STATUS_NAMES = { ny: 'Ny', aktiv: 'Aktiv', avslutad: 'Avslutad', avböjd: 'Avböjd' };
// Status för stödmejlet till en flergångsstödjare: skickat, misslyckat eller inte skickat än.
function stodStatus(a) {
  if (!a.recurring) return '';
  const last = a.recurringLast;
  const day = (iso) => String(iso || '').slice(0, 10);
  const next = a.status === 'aktiv' && a.paid ? nextStod(a) : null;
  let pill;
  if (last && !last.ok) pill = `<span class="pill unpaid" title="${esc(last.status)}">Stödmejl misslyckades ${day(last.at)}</span><span class="sub">${esc(last.status)} · försöker igen automatiskt nästa dygn</span>`;
  else if (a.recurringSentAt) pill = `<span class="pill paid">Stödmejl skickat ${day(a.recurringSentAt)}</span>${last && last.manual ? '<span class="sub">skickat manuellt</span>' : ''}`;
  else pill = '<span class="pill utgången">Stödmejl ej skickat än</span>';
  return `<div class="stod-status">${pill}${a.renewedBy ? '<span class="sub">har stöttat igen – inga fler mejl</span>' : next && !(last && !last.ok) ? `<span class="sub">nästa stödmejl ${next}</span>` : ''}</div>`;
}
function renderAds() {
  const groups = {
    aktuella: (a) => a.status === 'ny' || a.status === 'aktiv',
    nya: (a) => a.status === 'ny',
    aktiva: (a) => a.status === 'aktiv',
    avslutade: (a) => a.status === 'avslutad' || a.status === 'avböjd',
    alla: () => true,
  };
  const list = S.ads.filter((a) => (search.trim() ? true : groups[adFilter](a)) && matches(a, ['company', 'contactName', 'email', 'invoiceEmail', 'orgNumber'])).sort((a, b) => (a.status === 'ny' ? -1 : 0) - (b.status === 'ny' ? -1 : 0) || String(b.paidAt || b.createdAt).localeCompare(String(a.paidAt || a.createdAt)));
  const active = S.ads.filter((a) => a.status === 'aktiv');
  const unpaid = S.ads.filter((a) => !a.paid && a.status !== 'avböjd');
  const total = S.ads.filter((a) => a.paid).reduce((s, a) => s + a.price, 0);
  $('#view').innerHTML = `
    <div class="toolbar"><h1>Annonser</h1><button class="btn btn-sm" id="new-ad">+ Lägg till annons manuellt</button></div>
    ${howto('ads')}
    ${isOwner() ? `<p class="help">Nya beställningar mejlas till <strong>${esc(S.settings.notifyEmail || 'huvudadministratören')}</strong>. Ändra under <a href="#settings">Inställningar</a>.</p>` : ''}
    <div class="stat-row">
      <div class="stat"><span>Aktiva annonser</span><strong>${active.length}</strong></div>
      <div class="stat"><span>Nya beställningar</span><strong>${S.ads.filter((a) => a.status === 'ny').length}</strong></div>
      <div class="stat"><span>Obetalda</span><strong>${unpaid.length}</strong></div>
      <div class="stat"><span>Inbetalt totalt</span><strong>${kr(total)}</strong></div>
    </div>
    ${searchBox('Sök på referens (t.ex. 0012), företag, e-post eller belopp')}
    <div class="filters">${Object.keys(groups).map((k) => `<button data-f="${k}" class="${k === adFilter && !search.trim() ? 'on' : ''}">${k[0].toUpperCase() + k.slice(1)}</button>`).join('')}</div>
    <div class="table-wrap">${list.length ? `<table>
      <thead><tr><th>Referens</th><th></th><th>Företag</th><th>Start</th><th>Belopp</th><th>Betalning</th><th>Status</th><th></th></tr></thead>
      <tbody>${list.map((a) => {
        const next = a.status === 'aktiv' && a.paid ? nextStod(a) : null;
        return `<tr>
        <td class="num ref">${ref(a.orderNo)}</td>
        <td>${a.logo ? `<img src="${esc(a.logo)}" class="thumb" alt="">` : ''}</td>
        <td><strong>${esc(a.company)}</strong>${hasHeart(a) ? ' ' + HEART + (heartCount(a) > 1 ? `<span class="muted"> ×${heartCount(a)}</span>` : '') : ''} <span class="tag tag-${a.org}">${a.org === 'nkc' ? 'NKC' : a.org === 'both' ? 'Båda' : 'Hosianna'}</span><span class="sub">${esc(tierOf(a) === 'none' && a.packageName ? a.packageName : TIER_NAMES[tierOf(a)])}${a.recurring ? ' · vill vara flergångsstödjare' + (hasHeart(a) ? '' : ' (hjärta från andra betalda beställningen)') : ''}${orderOfCompany(a)}</span><span class="sub">${esc(a.contactName)} · ${esc(a.email)}</span></td>
        <td class="num">${a.startDate || '<span class="muted">Ej publicerad</span>'}<span class="sub">${esc(a.packageName)}</span>${stodStatus(a)}</td>
        <td class="num">${kr(a.price)}</td>
        <td>${a.payment === 'faktura' ? `Faktura${a.invoiceEmail ? `<span class="sub">${esc(a.invoiceEmail)}</span>` : ''}` : 'Swish'}<br><span class="pill ${a.paid ? 'paid' : 'unpaid'}">${a.paid ? 'Betald' : 'Ej betald'}</span></td>
        <td><span class="pill ${a.status === 'avslutad' ? 'utgången' : esc(a.status)}">${esc(STATUS_NAMES[a.status] || a.status)}</span></td>
        <td><div class="actions">
          ${a.status === 'ny' ? `<button class="primary" data-act="activate" data-id="${a.id}">Betald – publicera</button>` : ''}
          ${!a.paid && a.status !== 'ny' ? `<button data-act="paid" data-id="${a.id}">Markera betald</button>` : ''}
          <button data-act="edit" data-id="${a.id}">Redigera</button>
          ${a.recurring && a.paid && !a.renewedBy && a.email ? `<button data-act="remind" data-id="${a.id}">Skicka stödmejl nu</button>` : ''}
          <button class="danger" data-act="del" data-id="${a.id}">Ta bort</button>
        </div></td></tr>`;
      }).join('')}</tbody></table>` : '<p class="empty">Inga annonser här.</p>'}</div>
    <p class="help" style="margin-top:14px">Annonser har ingen giltighetstid. De publiceras när du klickar <em>Betald – publicera</em> efter att betalningen har kommit, och syns så länge status är <em>aktiv</em>. Vill du ta bort en annons från sidan sätter du status <em>Avslutad</em>. <em>Baspaketet</em> visar bara företagsnamnet och <em>Mellanpaketet</em> loggan på sidan Sponsorer. <em>Stora paketet</em> rullar dessutom på startsidan med länkar. På sidan Sponsorer står den senast betalda först. Företag som vill vara flergångsstödjare får ett hjärta (${HEART}) först när de har betalat sin andra beställning. Samma företag känns igen på organisationsnumret och visas bara en gång på sidan Sponsorer. Flergångsstödjare får ett stödmejl ${S.settings.recurringMonths || 6} månader efter publiceringen och sedan var ${S.settings.recurringMonths || 6}:e månad, tills de har stöttat igen. Andra företag får inga påminnelser.</p>`;
  document.querySelectorAll('.filters button').forEach((b) => (b.onclick = () => { adFilter = b.dataset.f; search = ''; renderAds(); }));
  bindSearch(renderAds); bindHowto();
  $('#new-ad').onclick = () => adForm();
  document.querySelectorAll('[data-act]').forEach((b) => (b.onclick = async () => {
    const a = S.ads.find((x) => x.id === b.dataset.id);
    const fd = (o) => { const f = new FormData(); for (const [k, v] of Object.entries(o)) f.set(k, v); return f; };
    try {
      if (b.dataset.act === 'activate') { await api('PUT', '/ads/' + a.id, fd({ status: 'aktiv', paid: '1' })); toast(`${a.company} är publicerad`); }
      if (b.dataset.act === 'paid') { await api('PUT', '/ads/' + a.id, fd({ paid: '1' })); toast('Markerad som betald'); }
      if (b.dataset.act === 'remind') { if (!confirm(`Skicka stödmejlet till ${a.email} nu?`)) return; const r = await api('POST', `/ads/${a.id}/remind`); if (r.sent) toast('Stödmejlet är skickat till ' + a.email); else alert('Stödmejlet gick inte iväg: ' + r.status); }
      if (b.dataset.act === 'edit') return adForm(a);
      if (b.dataset.act === 'del') { if (!confirmDel(`annonsen för ${a.company}`)) return; await api('DELETE', '/ads/' + a.id); toast('Borttagen'); }
      await load();
    } catch (e) { alert(e.message); }
  }));
}
function adForm(a) {
  const isNew = !a;
  a = a || { startDate: S.today, payment: 'faktura', status: 'aktiv', paid: true, tier: 'stor' };
  openForm({
    title: isNew ? 'Ny annons' : `${ref(a.orderNo)} – ${a.company}`,
    fields: [
      { name: 'org', label: 'Stödjer', type: 'select', value: a.org || 'hosianna', options: [...ORG_OPTS, ['both', 'Båda (Hosiannaskolan och NKC)']] },
      { name: 'company', label: 'Företag *', value: a.company, required: true },
      { type: 'html', html: '<div class="grid-2">' },
      { name: 'tier', label: 'Paket', type: 'select', value: tierOf(a), options: AD_TIER_OPTS },
      { name: 'recurring', label: 'Flergångsstödjare (hjärta vid loggan)', type: 'checkbox', value: a.recurring },
      { type: 'html', html: '</div>' },
      { name: 'adText', label: 'Annonstext (kort, bara stora paketet)', value: a.adText },
      { type: 'html', html: '<div class="grid-3">' },
      { name: 'website', label: 'Webbplats', value: a.website },
      { name: 'facebook', label: 'Facebook', value: a.facebook },
      { name: 'instagram', label: 'Instagram', value: a.instagram },
      { type: 'html', html: '</div>' },
      { type: 'file', name: 'logo', label: 'Logotyp', current: a.logo, removeName: 'removeLogo' },
      { type: 'html', html: '<div class="grid-2">' },
      { name: 'startDate', label: 'Publicerad', type: 'date', value: a.startDate || '', help: 'Sätts automatiskt när du publicerar. Stödmejlet räknas från detta datum.' },
      { name: 'price', label: 'Belopp (kr)', type: 'number', min: 0, value: a.price ?? '' },
      { type: 'html', html: '</div>' },
      { name: 'packageName', label: 'Paket/benämning (fritext)', value: a.packageName || '', help: 'Vid Inget paket visas texten under företaget på sidan Sponsorer i stället för ett paketnamn. Lämna tomt så står det inget.' },
      { type: 'html', html: '<div class="grid-2">' },
      { type: 'html', html: '</div><div class="grid-2">' },
      { name: 'contactName', label: 'Kontaktperson', value: a.contactName },
      { name: 'email', label: 'E-post (för stödmejl till flergångsstödjare)', type: 'email', value: a.email },
      { type: 'html', html: '</div><div class="grid-2">' },
      { name: 'phone', label: 'Telefon', value: a.phone },
      { name: 'payment', label: 'Betalsätt', type: 'select', value: a.payment, options: [['swish', 'Swish'], ['faktura', 'Faktura']] },
      { type: 'html', html: '</div><div class="grid-2">' },
      { name: 'orgNumber', label: 'Org.nr', value: a.orgNumber },
      { name: 'invoiceEmail', label: 'E-post för fakturan', type: 'email', value: a.invoiceEmail },
      { type: 'html', html: '</div>' },
      { name: 'invoiceRef', label: 'Fakturareferens', value: a.invoiceRef },
      { name: 'invoiceAddress', label: 'Fakturaadress', type: 'textarea', rows: 3, value: a.invoiceAddress },
      { name: 'status', label: 'Status', type: 'select', value: a.status, options: [['ny', 'Ny (ej publicerad)'], ['aktiv', 'Aktiv (syns på sidan)'], ['avslutad', 'Avslutad (syns inte längre)'], ['avböjd', 'Avböjd']] },
      { name: 'paid', label: 'Betald', type: 'checkbox', value: a.paid },
      { name: 'note', label: 'Intern anteckning', type: 'textarea', rows: 2, value: a.note },
    ],
    submit: (fd) => isNew ? api('POST', '/ads', fd) : api('PUT', '/ads/' + a.id, fd),
  });
}

// ---------- Dagbok ----------
function shareLinks(p) {
  const url = S.settings.baseUrl.replace(/\/$/, '') + '/dagbok/' + p.id;
  return `<div class="share-row">
    <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}">Dela på Facebook</a>
    <a class="btn btn-ghost btn-sm" target="_blank" href="/dagbok/${p.id}">Öppna (dela till Instagram)</a>
    <button class="btn btn-ghost btn-sm" data-copy="${esc(url)}">Kopiera länk</button></div>`;
}
function renderPosts() {
  const list = [...S.posts].sort(postCmp);
  const sameDate = (i, j) => list[j] && list[j].date === list[i].date;
  $('#view').innerHTML = `
    <div class="toolbar"><h1>Dagbok</h1><button class="btn btn-sm" id="new-post">+ Nytt inlägg</button></div>
    <div class="table-wrap">${list.length ? `<table><thead><tr><th></th><th>Rubrik</th><th>Datum</th><th>Visas</th><th>Dela</th><th></th></tr></thead><tbody>
    ${list.map((p, i) => `<tr>
      <td>${p.image ? `<img src="${esc(p.image)}" class="thumb thumb-lg" alt="">` : ''}</td>
      <td><strong>${esc(p.title)}</strong>${(p.images || []).length ? ` <span class="muted">+${p.images.length} bilder</span>` : ''}${p.org === 'nkc' ? ' <span class="tag">NKC</span>' : p.org === 'both' ? ' <span class="tag">Båda</span>' : ''}<span class="sub">${esc((p.body || '').slice(0, 90))}…</span></td>
      <td class="num">${p.date}${sameDate(i, i - 1) || sameDate(i, i + 1) ? `<div class="actions post-order">${sameDate(i, i - 1) ? `<button data-pup="${p.id}" title="Visa före inlägget ovanför (samma datum)">↑</button>` : ''}${sameDate(i, i + 1) ? `<button data-pdown="${p.id}" title="Visa efter inlägget nedanför (samma datum)">↓</button>` : ''}</div>` : ''}</td>
      <td><span class="pill ${p.published ? 'aktiv' : 'utgången'}">${p.published ? 'Publicerad' : 'Utkast'}</span></td>
      <td>${p.published ? shareLinks(p) : '<span class="sub">Publicera först</span>'}</td>
      <td><div class="actions"><button data-edit="${p.id}">Redigera</button><button class="danger" data-del="${p.id}">Ta bort</button></div></td>
    </tr>`).join('')}</tbody></table>` : '<p class="empty">Inga inlägg ännu. Skriv det första!</p>'}</div>
    <p class="help" style="margin-top:14px">Inläggen visas med nyaste datum först. Har flera inlägg samma datum kan du ändra ordningen mellan dem med pilarna vid datumet.</p>
    <p class="help"><strong>Dela till sociala medier:</strong> Facebook-knappen öppnar Facebooks delningsruta med inläggets rubrik, text och bild. Instagram tillåter inte delning via länk – öppna inlägget på mobilen och tryck <em>Instagram</em> så öppnas delningsmenyn (eller laddas bilden ned och texten kopieras).</p>`;
  $('#new-post').onclick = () => postForm();
  // Byt plats med grannen som har samma datum och numrera om inläggen det datumet.
  const movePost = async (id, dir) => {
    const p = list.find((x) => x.id === id);
    const day = list.filter((x) => x.date === p.date);
    const i = day.indexOf(p), j = i + dir; [day[i], day[j]] = [day[j], day[i]];
    for (let k = 0; k < day.length; k++) { const f = new FormData(); f.set('orderOnly', '1'); f.set('order', k + 1); await api('PUT', '/posts/' + day[k].id, f); }
    load();
  };
  document.querySelectorAll('[data-pup]').forEach((b) => (b.onclick = () => movePost(b.dataset.pup, -1)));
  document.querySelectorAll('[data-pdown]').forEach((b) => (b.onclick = () => movePost(b.dataset.pdown, 1)));
  document.querySelectorAll('[data-edit]').forEach((b) => (b.onclick = () => postForm(S.posts.find((p) => p.id === b.dataset.edit))));
  document.querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!confirmDel('inlägget')) return; await api('DELETE', '/posts/' + b.dataset.del); load(); }));
  document.querySelectorAll('[data-copy]').forEach((b) => (b.onclick = async () => { await navigator.clipboard.writeText(b.dataset.copy); toast('Länk kopierad'); }));
}
// Samma ordning som på webbplatsen: nyaste datum först, sedan ordningen från pilarna.
function postCmp(a, b) {
  return b.date.localeCompare(a.date) || (a.order || 0) - (b.order || 0) || (b.createdAt || '').localeCompare(a.createdAt || '');
}
function postForm(p) {
  const isNew = !p; p = p || { date: S.today, published: true, org: 'hosianna' };
  openForm({
    title: isNew ? 'Nytt dagboksinlägg' : 'Redigera inlägg',
    fields: [
      { name: 'title', label: 'Rubrik *', value: p.title, required: true },
      { name: 'body', label: 'Text', type: 'textarea', rows: 12, value: p.body, help: 'Tom rad = nytt stycke. **fet text** för fetstil. Länkar blir klickbara.' },
      EN_OPEN, { name: 'title_en', label: 'Title', value: p.title_en }, { name: 'body_en', label: 'Text', type: 'textarea', rows: 8, value: p.body_en }, EN_CLOSE,
      { type: 'file', name: 'image', label: 'Huvudbild (visas i listan på startsidan och när inlägget delas)', current: p.image, removeName: 'removeImage' },
      { type: 'html', html: (p.images || []).length ? `<div class="field">Fler bilder i inlägget<div class="post-extra-imgs">${p.images.map((src) => `<label class="post-extra-img"><img src="${esc(src)}" alt=""><span class="check"><input type="checkbox" name="removeImages[]" value="${esc(src)}"> ta bort</span></label>`).join('')}</div></div>` : '' },
      { type: 'file', name: 'images[]', label: (p.images || []).length ? 'Lägg till fler bilder' : 'Fler bilder (visas bara inne i inlägget)', multiple: true, help: 'Du kan välja flera bilder på en gång. De visas under texten när man öppnar inlägget och kan klickas upp i stort format.' },
      { type: 'html', html: '<div class="grid-2">' },
      { name: 'date', label: 'Datum', type: 'date', value: p.date },
      { name: 'org', label: 'Hör till', type: 'select', value: p.org, options: [...ORG_OPTS, ['both', 'Båda (Hosiannaskolan och NKC)']] },
      { type: 'html', html: '</div>' },
      { name: 'published', label: 'Publicerad (synlig på webbplatsen)', type: 'checkbox', value: p.published },
    ],
    submit: (fd) => isNew ? api('POST', '/posts', fd) : api('PUT', '/posts/' + p.id, fd),
  });
}

// ---------- Startbildspel ----------
function renderHero() {
  const list = [...S.heroSlides].sort((a, b) => a.order - b.order);
  $('#view').innerHTML = `
    <div class="toolbar"><h1>Bildspel på startsidan</h1><div><a class="btn btn-ghost btn-sm" href="/" target="_blank">Visa startsidan</a> <button class="btn btn-sm" id="new-hero">+ Lägg till bilder</button></div></div>
    <p class="help">Bilderna rullar överst på startsidan (Dagbok) i den ordning de står här. Liggande bilder, minst 1 200 pixlar breda, blir bäst. Kontrollera att ni har rätt att använda bilderna.</p>
    ${list.length ? `<div class="cards">${list.map((s, i) => `
      <div class="card">
        <img src="${esc(s.image)}" alt="" class="hero-thumb">
        <div class="card-body"><span class="sub muted">Bild ${i + 1} av ${list.length}</span><h3>${esc(s.caption || '(ingen bildtext)')}</h3>${s.caption_en ? `<span class="sub muted">EN: ${esc(s.caption_en)}</span>` : ''}</div>
        <div class="actions">
          ${i > 0 ? `<button data-up="${s.id}" title="Flytta tidigare">←</button>` : ''}${i < list.length - 1 ? `<button data-down="${s.id}" title="Flytta senare">→</button>` : ''}
          <button data-edit="${s.id}">Redigera</button><button class="danger" data-del="${s.id}">Ta bort</button>
        </div>
      </div>`).join('')}</div>` : '<div class="panel empty">Inga bilder i bildspelet. Då visas bara rubriken på startsidan.</div>'}`;
  $('#new-hero').onclick = () => openForm({
    title: 'Lägg till bilder i bildspelet', submitLabel: 'Ladda upp',
    fields: [
      { type: 'file', name: 'images[]', label: 'Bilder *', multiple: true, required: true, help: 'Du kan välja flera bilder på en gång.' },
      { name: 'caption', label: 'Bildtext (valfri, gäller alla valda bilder)' },
      EN_OPEN, { name: 'caption_en', label: 'Caption' }, EN_CLOSE,
    ],
    submit: (fd) => api('POST', '/hero', fd),
  });
  document.querySelectorAll('[data-edit]').forEach((b) => (b.onclick = () => {
    const s = S.heroSlides.find((x) => x.id === b.dataset.edit);
    openForm({
      title: 'Redigera bild',
      fields: [
        { type: 'file', name: 'image', label: 'Byt bild', current: s.image },
        { name: 'caption', label: 'Bildtext', value: s.caption },
        EN_OPEN, { name: 'caption_en', label: 'Caption', value: s.caption_en }, EN_CLOSE,
      ],
      submit: (fd) => api('PUT', '/hero/' + s.id, fd),
    });
  }));
  document.querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!confirmDel('bilden från bildspelet')) return; await api('DELETE', '/hero/' + b.dataset.del); load(); }));
  const move = async (id, dir) => {
    const i = list.findIndex((x) => x.id === id), j = i + dir; [list[i], list[j]] = [list[j], list[i]];
    for (let k = 0; k < list.length; k++) { const f = new FormData(); f.set('orderOnly', '1'); f.set('order', k + 1); await api('PUT', '/hero/' + list[k].id, f); }
    load();
  };
  document.querySelectorAll('[data-up]').forEach((b) => (b.onclick = () => move(b.dataset.up, -1)));
  document.querySelectorAll('[data-down]').forEach((b) => (b.onclick = () => move(b.dataset.down, 1)));
  renderMediaSlots();
}

// ---------- Bild/video-platserna på startsidan ----------
const SLOT_NAMES = { a: 'Plats 1 – under text 1 och knapparna', b: 'Plats 2 – efter den sista texten' };
function mediaPreview(m) {
  if (!m || !m.src) return '<div class="media-empty">Tom – visas inte på startsidan</div>';
  if (m.type === 'video') return `<video src="${esc(m.src)}" class="hero-thumb" muted preload="metadata"></video>`;
  return `<img src="${esc(m.src)}" alt="" class="hero-thumb">`;
}
function renderMediaSlots() {
  const M = S.homeMedia || {};
  // Bilderna på startsidan läggs nu under Texter. Platserna visas bara så länge det ligger en video kvar.
  if (!['a', 'b'].some((k) => M[k] && M[k].src)) return;
  const kind = { image: 'Stillbild', video: 'Videofil' };
  $('#view').insertAdjacentHTML('beforeend', `
    <div class="toolbar" style="margin-top:40px"><h1>Bilder och video på startsidan</h1></div>
    <p class="help">Bilderna på startsidan lägger du nu under <a href="#sections">Texter</a> (en bild per textblock). Här ligger en video kvar. Den visas tills du tar bort den, och sedan försvinner den här rutan.</p>
    <div class="cards">${['a', 'b'].map((k) => { const m = M[k] || {}; return `
      <div class="card">${mediaPreview(m)}
        <div class="card-body"><span class="sub muted">${esc(SLOT_NAMES[k])}</span><h3>${m.src ? esc(m.caption || '(ingen bildtext)') : 'Tom'}</h3>${m.src ? `<span class="sub muted">${kind[m.type] || ''}${m.type === 'video' && m.autoplay ? ' · spelas automatiskt utan ljud' : ''}</span>` : ''}</div>
        <div class="actions"><button data-media="${k}">${m.src ? 'Ändra' : 'Lägg till'}</button>${m.src ? `<button class="danger" data-media-del="${k}">Ta bort</button>` : ''}</div>
      </div>`; }).join('')}</div>`);
  document.querySelectorAll('[data-media]').forEach((b) => (b.onclick = () => {
    const k = b.dataset.media, m = M[k] || {};
    openForm({
      title: SLOT_NAMES[k],
      fields: [
        { type: 'select', name: 'type', label: 'Typ', value: m.type || 'image', options: [['image', 'Stillbild'], ['video', 'Videofil (mp4, webm eller mov, max 80 MB)']] },
        { type: 'file', name: 'file', label: 'Bild eller videofil', accept: 'image/*,video/mp4,video/webm,video/quicktime', help: m.src ? 'Lämna tomt för att behålla nuvarande fil.' : '' },
        { type: 'checkbox', name: 'autoplay', label: 'Videofil: spela automatiskt utan ljud och i loop (som en rörlig bild)', value: m.autoplay },
        { name: 'caption', label: 'Bildtext (valfri)', value: m.caption },
        EN_OPEN, { name: 'caption_en', label: 'Caption', value: m.caption_en }, EN_CLOSE,
      ],
      submit: (fd) => api('PUT', '/media/' + k, fd),
    });
  }));
  document.querySelectorAll('[data-media-del]').forEach((b) => (b.onclick = async () => {
    if (!confirmDel('bilden/videon från startsidan')) return;
    const f = new FormData(); f.set('remove', '1'); await api('PUT', '/media/' + b.dataset.mediaDel, f); load();
  }));
}

// ---------- Galleri ----------
function renderGallery() {
  const list = [...S.gallery].sort((a, b) => (b.date || '').localeCompare(a.date || ''));
  $('#view').innerHTML = `
    <div class="toolbar"><h1>Galleri</h1><button class="btn btn-sm" id="new-g">+ Lägg till bilder</button></div>
    ${S.settings.showGallery ? '' : `<div class="notice"><strong>Galleriet är gömt på webbplatsen.</strong> Fliken Galleri och bilderna på sidorna Hosiannaskolan och NKC visas inte. Du kan lägga in bilder här ändå, och visa galleriet när det är klart under ${isOwner() ? '<a href="#settings">Inställningar</a>' : 'Inställningar (huvudadministratören)'}.</div>`}
    ${list.length ? `<div class="cards">${list.map((g) => `
      <div class="card">
        <div class="pair">${g.before ? `<img src="${esc(g.before)}" alt="Före">` : '<span>Ingen före-bild</span>'}${g.after ? `<img src="${esc(g.after)}" alt="Efter">` : '<span>Ingen efter-bild</span>'}</div>
        <div class="card-body"><h3>${esc(g.title)}</h3>${g.org === 'nkc' ? '<span class="tag">NKC</span> ' : g.org === 'both' ? '<span class="tag">Båda</span> ' : ''}<span class="sub muted">${esc(g.date || '')}</span></div>
        <div class="actions"><button data-edit="${g.id}">Redigera</button><button class="danger" data-del="${g.id}">Ta bort</button></div>
      </div>`).join('')}</div>` : '<div class="panel empty">Inga bilder ännu. Lägg till ett före/efter-par – eller bara en bild i taget och komplettera med efter-bilden senare.</div>'}`;
  $('#new-g').onclick = () => galleryForm();
  document.querySelectorAll('[data-edit]').forEach((b) => (b.onclick = () => galleryForm(S.gallery.find((g) => g.id === b.dataset.edit))));
  document.querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!confirmDel('bilderna')) return; await api('DELETE', '/gallery/' + b.dataset.del); load(); }));
}
function galleryForm(g) {
  const isNew = !g; g = g || { date: S.today, org: 'both' };
  openForm({
    title: isNew ? 'Nya bilder' : 'Redigera bilder',
    fields: [
      { name: 'title', label: 'Rubrik', value: g.title, help: 'T.ex. ”Matsalen” eller ”Entrén”' },
      { type: 'file', name: 'before', label: 'Före-bild', current: g.before, removeName: 'remove_before' },
      { type: 'file', name: 'after', label: 'Efter-bild', current: g.after, removeName: 'remove_after', help: 'Med båda bilderna kan besökarna dra ett reglage för att jämföra.' },
      { name: 'caption', label: 'Bildtext', type: 'textarea', rows: 3, value: g.caption },
      EN_OPEN, { name: 'title_en', label: 'Title', value: g.title_en }, { name: 'caption_en', label: 'Caption', type: 'textarea', rows: 3, value: g.caption_en }, EN_CLOSE,
      { type: 'html', html: '<div class="grid-2">' },
      { name: 'date', label: 'Datum', type: 'date', value: g.date },
      { name: 'org', label: 'Hör till', type: 'select', value: g.org, options: GALLERY_ORG_OPTS },
      { type: 'html', html: '</div>' },
    ],
    submit: (fd) => isNew ? api('POST', '/gallery', fd) : api('PUT', '/gallery/' + g.id, fd),
  });
}

// ---------- Texter ----------
function renderSections() {
  $('#view').innerHTML = `<div class="toolbar"><h1>Texter på webbplatsen</h1></div>
    <p class="help">Varje sida är byggd av textblock i den ordning de står här. Den första texten blir sidans rubrik och ingress, och dess bild visas under ingressen. I de andra blocken visas bilden stor under texten, eller ovanför om du väljer det under Redigera. Växla gärna mellan text och bild, så blir sidan lättare att läsa. Lägg till block med <strong>+ Nytt textblock</strong>, välj bild under <strong>Redigera</strong> och flytta blocken med pilarna. Rubriken får vara tom. De stora bilderna högst upp på startsidan ändrar du under <a href="#hero">Bildspel</a>, och bilderna i galleriet under <a href="#gallery">Galleri</a>.</p>
    ${Object.entries(PAGE_NAMES).map(([page, name]) => {
      const list = S.sections.filter((s) => s.page === page).sort((a, b) => a.order - b.order);
      return `<div class="page-group"><h2>${esc(name)} <span><a class="btn btn-ghost btn-sm" href="${({ home: '/', annonser: '/annonser', galleri: '/galleri', hosianna: '/hosiannaskolan', nkc: '/nkc' })[page]}" target="_blank">Visa sidan</a> <button class="btn btn-sm" data-add="${page}">+ Nytt textblock</button></span></h2>
      ${list.map((s, i) => `<div class="section-row">${s.image ? `<img src="${esc(s.image)}" alt="" class="section-thumb">` : '<span class="section-thumb none">Ingen bild</span>'}<div><span class="first">${esc(blockPlace(page, i))}</span>${s.image && i > 0 ? ` <span class="muted sub">· bild ${s.imagePos === 'above' ? 'ovanför' : 'under'} texten</span>` : ''}${s.body_en ? '' : ' <span class="pill unpaid">saknar engelska</span>'}<h3>${esc(s.heading || '(utan rubrik)')}</h3><p>${esc((s.body || '').slice(0, 180))}${(s.body || '').length > 180 ? '…' : ''}</p></div>
        <div class="actions">${i > 0 ? `<button data-up="${s.id}" title="Flytta upp">↑</button>` : ''}${i < list.length - 1 ? `<button data-down="${s.id}" title="Flytta ned">↓</button>` : ''}<button data-edit="${s.id}">Redigera</button><button class="danger" data-del="${s.id}">Ta bort</button></div></div>`).join('') || '<p class="muted">Inga texter.</p>'}</div>`;
    }).join('')}`;
  document.querySelectorAll('[data-add]').forEach((b) => (b.onclick = () => sectionForm(null, b.dataset.add)));
  document.querySelectorAll('[data-edit]').forEach((b) => (b.onclick = () => sectionForm(S.sections.find((s) => s.id === b.dataset.edit))));
  document.querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!confirmDel('textblocket')) return; await api('DELETE', '/sections/' + b.dataset.del); load(); }));
  const move = async (id, dir) => {
    const s = S.sections.find((x) => x.id === id);
    const list = S.sections.filter((x) => x.page === s.page).sort((a, b) => a.order - b.order);
    const i = list.indexOf(s), j = i + dir; [list[i], list[j]] = [list[j], list[i]];
    for (let k = 0; k < list.length; k++) { const f = new FormData(); f.set('orderOnly', '1'); f.set('order', k + 1); await api('PUT', '/sections/' + list[k].id, f); }
    load();
  };
  document.querySelectorAll('[data-up]').forEach((b) => (b.onclick = () => move(b.dataset.up, -1)));
  document.querySelectorAll('[data-down]').forEach((b) => (b.onclick = () => move(b.dataset.down, 1)));
}
// Var blocket visas på sidan.
function blockPlace(page, i) {
  if (i === 0) return page === 'home' ? 'Text 1 – rubriken på bildspelet, texten under' : 'Sidrubrik & ingress';
  if (page === 'home') return i === 1 ? 'Text 2 – före rutorna och företagen' : `Text ${i + 1} – efter rutorna och företagen`;
  return 'Textblock ' + (i + 1);
}
function sectionForm(s, page) {
  const isNew = !s; s = s || { page };
  openForm({
    title: `${isNew ? 'Nytt textblock' : 'Redigera text'} – ${PAGE_NAMES[s.page]}`,
    fields: [
      { type: 'html', html: `<input type="hidden" name="page" value="${esc(s.page)}">` },
      { name: 'heading', label: 'Rubrik', value: s.heading },
      { name: 'body', label: 'Text', type: 'textarea', rows: 12, value: s.body, help: 'Tom rad = nytt stycke. **fet text** för fetstil. Länkar blir klickbara.' },
      EN_OPEN, { name: 'heading_en', label: 'Heading', value: s.heading_en }, { name: 'body_en', label: 'Text', type: 'textarea', rows: 10, value: s.body_en }, EN_CLOSE,
      { type: 'file', name: 'image', label: 'Bild (valfri)', current: s.image, removeName: 'removeImage', help: 'Visas stor i blocket. I det första blocket visas den under ingressen.' },
      { name: 'imagePos', label: 'Bildens placering', type: 'select', value: s.imagePos === 'above' ? 'above' : 'below', options: [['below', 'Under texten'], ['above', 'Ovanför texten']] },
    ],
    submit: (fd) => isNew ? api('POST', '/sections', fd) : api('PUT', '/sections/' + s.id, fd),
  });
}

// ---------- Paket och priser ----------
function renderPackages() {
  const list = [...S.packages].sort((a, b) => TIER_ORDER.indexOf(tierOf(a)) - TIER_ORDER.indexOf(tierOf(b)) || a.price - b.price);
  $('#view').innerHTML = `<div class="toolbar"><h1>Paket & priser</h1><button class="btn btn-sm" id="new-p">+ Nytt paket</button></div>
    <p class="help"><strong>Baspaket:</strong> företagsnamnet visas på sidan Sponsorer. <strong>Mellanpaket:</strong> loggan visas på sidan Sponsorer. <strong>Stora paketet:</strong> loggan rullar på startsidan med länk till hemsida, Facebook och Instagram, och visas också på sidan Sponsorer. Paketen har ingen giltighetstid.</p>
    <p class="help">Priset är ett <em>frånpris</em>. Företaget kan skriva in ett högre belopp, och det beloppet står då på beställningen. Ett lägre belopp går inte att skicka. Med frånpris 0 väljer företaget själv beloppet.</p>
    <div class="table-wrap"><table><thead><tr><th>Namn</th><th>Typ</th><th>Frånpris</th><th>Beskrivning</th><th>Visas</th><th></th></tr></thead><tbody>
    ${list.map((p) => `<tr><td><strong>${esc(p.name)}</strong></td><td>${esc(TIER_NAMES[tierOf(p)])}</td><td class="num">${p.price ? 'från ' + kr(p.price) : '<span class="pill unpaid">Ej satt</span>'}</td><td>${esc(p.description)}</td>
      <td><span class="pill ${p.active ? 'aktiv' : 'utgången'}">${p.active ? 'Ja' : 'Dold'}</span></td>
      <td><div class="actions"><button data-edit="${p.id}">Redigera</button><button class="danger" data-del="${p.id}">Ta bort</button></div></td></tr>`).join('')}
    </tbody></table></div>`;
  $('#new-p').onclick = () => packageForm();
  document.querySelectorAll('[data-edit]').forEach((b) => (b.onclick = () => packageForm(S.packages.find((p) => p.id === b.dataset.edit))));
  document.querySelectorAll('[data-del]').forEach((b) => (b.onclick = async () => { if (!confirmDel('paketet')) return; await api('DELETE', '/packages/' + b.dataset.del); load(); }));
}
function packageForm(p) {
  const isNew = !p; p = p || { active: true, tier: 'bas', price: 0 };
  openForm({
    title: isNew ? 'Nytt paket' : 'Redigera paket', json: true,
    fields: [
      { name: 'name', label: 'Namn *', value: p.name, required: true, help: 'T.ex. ”Sponsor” eller ”Stora paketet”' },
      { name: 'tier', label: 'Typ', type: 'select', value: tierOf(p), options: TIER_OPTS },
      { name: 'price', label: 'Frånpris (kr)', type: 'number', min: 0, value: p.price, help: 'Lägsta belopp. 0 = företaget väljer själv.' },
      { name: 'description', label: 'Beskrivning', value: p.description },
      EN_OPEN, { name: 'name_en', label: 'Name', value: p.name_en }, { name: 'description_en', label: 'Description', value: p.description_en }, EN_CLOSE,
      { name: 'active', label: 'Visa på beställningssidan', type: 'checkbox', value: p.active },
    ],
    submit: (d) => isNew ? api('POST', '/packages', d) : api('PUT', '/packages/' + p.id, d),
  });
}

// ---------- Utskick ----------
const TPL_INFO = {
  orderConfirmation: ['Orderbekräftelse till kunden', () => 'Skickas direkt när ett företag beställer en annons. <code>{betalningsinfo}</code> blir Swish- eller fakturauppgifterna och <code>{flergångsstödjare}</code> en mening om flergångsstöd (tom om de inte kryssat i det).'],
  economy: ['Mejl till ekonomi', (st) => `Skickas till <strong>${esc(st.economyEmail || 'e-post till ekonomi (fyll i under Inställningar)')}</strong> vid varje annonsbeställning som betalas med faktura. Alltid på svenska.`],
  paymentCheck: ['Kontrollera inbetalning', (st) => `Skickas till <strong>${esc(st.economyEmail || 'e-post till ekonomi (fyll i under Inställningar)')}</strong> när ett företag beställer en annons och betalar med Swish, och när någon ger en gåva (Swish, bankgiro eller från utlandet) och vill synas som sponsor. Alltid på svenska. Vid en gåva är <code>{namn}</code> givarens namn och <code>{typ}</code> blir Gåva. Förhandsgranskningen visar en annons.`],
  giftConfirmation: ['Bekräftelse till givare', () => 'Skickas direkt när någon ger en gåva på sidan Ge en gåva, till den e-post givaren fyllt i. <code>{betalningsinfo}</code> blir Swish-, bankgiro- eller utlandsuppgifterna, <code>{betalningslänk}</code> en länk till sidan med Swish-koden och <code>{månadsgivare}</code> en mening med avsluta-länk (tom om de inte valt att bli månadsgivare).'],
  monthlyGift: ['Månadsmejl till månadsgivare', () => 'Skickas en gång i månaden till givare som kryssat i <em>Jag vill bli månadsgivare</em>: första gången en månad efter gåvan. <code>{gåvolänk}</code> leder till sidan Ge en gåva med deras organisation och betalsätt förvalda. Ha alltid med <code>{avslutalänk}</code>, så att de kan sluta få mejlet.'],
  recurring: ['Stödmejl till flergångsstödjare', (st) => `Det enda automatiska mejlet. Det går till företag som kryssat i <em>flergångsstödjare</em> och har betalat: första gången ${esc(st.recurringMonths || 6)} månader efter att annonsen publicerades, och sedan var ${esc(st.recurringMonths || 6)}:e månad igen tills de har stöttat igen via länken. Länken <code>{stödlänk}</code> leder till en dold sida där de själva väljer belopp.`],
};
let tplKey = 'orderConfirmation';
const ECO_TPL = ['economy', 'paymentCheck'];
const TPL_FIELDS_BY = {
  orderConfirmation: [['kontaktperson', 'Kontaktpersonens namn'], ['företag', 'Företagets namn'], ['organisation', 'Hosiannaskolan eller NKC'], ['ordernummer', 'Referensnummer, t.ex. branden 0012'], ['paket', 'Paketet de valt'], ['pris', 'Beställt belopp'], ['betalningsinfo', 'Swish- eller fakturauppgifter'], ['flergångsstödjare', 'Mening om flergångsstöd (tom om de inte kryssat i)'], ['organisationsnummer', 'Organisationsnummer'], ['webbplats', 'Webbplatsens adress'], ['avsändare', 'E-postadressen mejlen skickas från']],
  economy: [['beställningsnr', 'Beställningsnr, t.ex. branden 0012'], ['företag', 'Företagets namn'], ['organisationsnummer', 'Organisationsnummer'], ['kontaktperson', 'Kontaktperson'], ['epost', 'Kontaktens e-post'], ['telefon', 'Telefon'], ['paket', 'Paket'], ['pris', 'Belopp'], ['organisation', 'Vem de stödjer'], ['betalsätt', 'Faktura'], ['fakturauppgifter', 'Fakturamejl, adress och kundens referens'], ['betalningsinstruktion', 'Vad ekonomi ska göra']],
  paymentCheck: [['beställningsnr', 'Beställningsnr, t.ex. branden 0012'], ['typ', 'Gåva, eller Annons och paketet'], ['namn', 'Företagets eller givarens namn'], ['pris', 'Belopp'], ['betalsätt', 'Swish, Bankgiro eller Banköverföring från utlandet'], ['organisation', 'Vem de stödjer'], ['kontaktperson', 'Kontaktperson (vid gåva: givarens namn)'], ['organisationsnummer', 'Organisationsnummer (tomt vid gåva)'], ['epost', 'Kontaktens e-post (tomt vid gåva)'], ['telefon', 'Telefon']],
};
const TPL_FIELDS_RECURRING = [
  ['kontaktperson', 'Kontaktpersonens namn'], ['företag', 'Företagets namn'], ['organisation', 'Hosiannaskolan eller NKC'],
  ['startdatum', 'När annonsen publicerades'], ['paket', 'Paketet de har, t.ex. Stora paketet'],
  ['pris', 'Vad de betalade senast'], ['prisalternativ', 'Lista med alla paket och frånpriser'],
  ['stödlänk', 'Flergångsstödjare: länk till dold sida där de väljer belopp'], ['ordernummer', 'Ordernummer'], ['webbplats', 'Webbplatsens adress'], ['avsändare', 'E-postadressen mejlen skickas från'],
];
TPL_FIELDS_BY.recurring = TPL_FIELDS_RECURRING;
const GIFT_TPL = ['giftConfirmation', 'monthlyGift'];
TPL_FIELDS_BY.giftConfirmation = [['hälsning', 'Hej Anna! (eller bara Hej! om namn saknas)'], ['namn', 'Givarens namn (kan vara tomt)'], ['organisation', 'Hosiannaskolan eller NKC'], ['belopp', 'Beloppet'], ['beställningsnr', 'Givarens nummer, t.ex. branden 0012 (meddelande vid betalning)'], ['betalsätt', 'Swish, Bankgiro eller Banköverföring från utlandet'], ['betalningsinfo', 'Betalningsuppgifterna för valt betalsätt'], ['betalningslänk', 'Länk till sidan med betalningsinformation och Swish-kod'], ['månadsgivare', 'Mening med avsluta-länk (tom om de inte är månadsgivare)'], ['webbplats', 'Webbplatsens adress']];
TPL_FIELDS_BY.monthlyGift = [['hälsning', 'Hej Anna! (eller bara Hej! om namn saknas)'], ['namn', 'Givarens namn (kan vara tomt)'], ['organisation', 'Hosiannaskolan eller NKC'], ['belopp', 'Beloppet de gav första gången'], ['gåvolänk', 'Länk till Ge en gåva med deras val ifyllda'], ['betalningsinfo_utan_belopp', 'Betalningsuppgifterna utan belopp'], ['avslutalänk', 'Länk för att sluta få månadsmejlet'], ['beställningsnr', 'Givarens nummer, t.ex. branden 0012'], ['webbplats', 'Webbplatsens adress']];
function renderMail() {
  const tpl = S.mailTemplates[tplKey];
  const smtpOk = S.settings.smtp ? !!(S.settings.smtp.host && S.settings.smtp.from) : null;
  const status = S.demo
    ? '<div class="notice">Det här är testversionen: inga mejl skickas på riktigt. De hamnar bara i listan längst ned, så att du kan se exakt vad som skulle ha skickats.</div>'
    : smtpOk === false
      ? `<div class="notice"><strong>Mejl skickas inte ännu.</strong> E-postserver (SMTP) är inte inställd. ${isOwner() ? 'Fyll i den under <a href="#settings">Inställningar</a>.' : 'Be huvudadministratören fylla i den under Inställningar.'} Fram till dess sparas mejlen bara i listan nedan.</div>`
      : '';
  const isGift = GIFT_TPL.includes(tplKey);
  const ads = tplKey === 'recurring' ? S.ads.filter((a) => a.recurring) : S.ads;
  const gifts = (S.gifts || []).filter((g) => g.email && (tplKey !== 'monthlyGift' || g.monthly));
  const TPL_FIELDS = TPL_FIELDS_BY[tplKey];
  $('#view').innerHTML = `<div class="toolbar"><h1>Utskick</h1></div>
    ${status}
    <div class="filters tpl-tabs">${Object.keys(TPL_INFO).map((k) => `<button data-tpl="${k}" class="${k === tplKey ? 'on' : ''}">${esc(TPL_INFO[k][0])}</button>`).join('')}</div>
    <div class="panel"><h2>${esc(TPL_INFO[tplKey][0])}</h2>
      <p class="help">${TPL_INFO[tplKey][1](S.settings)}${tplKey === 'recurring' ? ' Tiden ändras under Inställningar.' : ''} Ord inom klammerparentes, som <code>${isGift ? '{organisation}' : '{företag}'}</code>, byts mot uppgifterna för varje ${isGift ? 'gåva' : 'beställning'}.</p>
      <form id="tpl-form">
        <label class="field">Ämnesrad<input name="subject" value="${esc(tpl.subject)}" required></label>
        <label class="field">Text<textarea name="body" rows="16" required>${esc(tpl.body)}</textarea></label>
        <details class="en-fields"${ECO_TPL.includes(tplKey) ? ' hidden' : ''}><summary>Engelska (skickas till dem som ${isGift ? 'gav' : 'beställde'} på engelska)</summary>
          <label class="field">Subject<input name="subject_en" value="${esc(tpl.subject_en)}"></label>
          <label class="field">Text<textarea name="body_en" rows="16">${esc(tpl.body_en)}</textarea></label>
        </details>
        <div class="tpl-fields"><strong>Fält du kan använda</strong> <span class="muted">(klicka för att lägga in där markören står)</span>
          <div>${TPL_FIELDS.map(([k, l]) => `<button type="button" class="chip" data-insert="{${k}}" title="${esc(l)}">{${k}}</button>`).join('')}</div>
          <dl class="tpl-legend">${TPL_FIELDS.map(([k, l]) => `<dt>{${k}}</dt><dd>${esc(l)}</dd>`).join('')}</dl>
        </div>
        <div class="tpl-actions">
          <button class="btn btn-sm" type="submit">Spara mallen</button>
          <button class="btn btn-ghost btn-sm" type="button" id="tpl-reset">Återställ standardtexten</button>
        </div>
      </form>
      <h3>Förhandsgranska</h3>
      <div class="tpl-preview-bar">
        ${isGift
          ? `<label class="field">Givare<select id="tpl-ad"><option value="">Anna Andersson (påhittat exempel)</option>${gifts.map((g) => `<option value="${g.id}">${esc(ref(g.orderNo))} ${esc(g.name || g.email)}</option>`).join('')}</select></label>`
          : `<label class="field">Annons<select id="tpl-ad"><option value="">Exempelföretaget AB (påhittat exempel)</option>${ads.map((a) => `<option value="${a.id}">${esc(ref(a.orderNo))} ${esc(a.company)} – ${a.startDate ? 'publicerad ' + esc(a.startDate) : 'ej publicerad'}</option>`).join('')}</select></label>`}
        <label class="field"${ECO_TPL.includes(tplKey) ? ' hidden' : ''}>Språk<select id="tpl-lang"><option value="sv">Svenska</option><option value="en">Engelska</option></select></label>
        <button class="btn btn-ghost btn-sm" type="button" id="tpl-test">Skicka test till mig</button>
      </div>
      <div class="mail-preview"><div class="mail-subject" id="pv-subject"></div><pre class="mail-text" id="pv-text"></pre></div>
    </div>
    <h2>Skickade mejl</h2>
    <p class="help">Alla mejl webbplatsen skickat: orderbekräftelser, mejl till ekonomi, aviseringar om nya beställningar, stödmejl till flergångsstödjare och mejl till givare.</p>
    <div class="table-wrap">${S.mailLog.length ? `<table><thead><tr><th>Tid</th><th>Till</th><th>Ämne</th><th>Status</th></tr></thead><tbody>
    ${S.mailLog.map((m) => `<tr><td class="num">${new Date(m.at).toLocaleString('sv-SE')}</td><td>${esc(m.to)}</td>
      <td><details><summary>${esc(m.subject)}</summary><div class="mail-text">${esc(m.text)}</div>${m.attachments ? `<span class="sub">Bilaga: ${m.attachments.map(esc).join(", ")}</span>` : ""}</details></td>
      <td><span class="pill ${m.status === 'skickat' ? 'aktiv' : 'unpaid'}">${esc(m.status)}</span></td></tr>`).join('')}
    </tbody></table>` : '<p class="empty">Inga utskick ännu.</p>'}</div>`;
  bindTemplate();
}
function bindTemplate() {
  document.querySelectorAll('.tpl-tabs [data-tpl]').forEach((b) => (b.onclick = () => { tplKey = b.dataset.tpl; renderMail(); }));
  const form = $('#tpl-form');
  let lastField = form.elements.body;
  form.querySelectorAll('input, textarea').forEach((el) => el.addEventListener('focus', () => (lastField = el)));
  const data = () => ({ key: tplKey, subject: form.elements.subject.value, body: form.elements.body.value, subject_en: form.elements.subject_en.value, body_en: form.elements.body_en.value });
  let t = null;
  const preview = async () => {
    try {
      const r = await api('POST', '/mail-template/preview', { ...data(), adId: $('#tpl-ad').value, lang: $('#tpl-lang').value });
      $('#pv-subject').textContent = 'Ämne: ' + r.subject + (r.to ? '   ·   Till: ' + r.to : '');
      $('#pv-text').textContent = r.text;
    } catch (e) { $('#pv-text').textContent = e.message; }
  };
  const later = () => { clearTimeout(t); t = setTimeout(preview, 300); };
  form.addEventListener('input', later);
  $('#tpl-ad').onchange = preview; $('#tpl-lang').onchange = () => { if ($('#tpl-lang').value === 'en') form.querySelector('details').open = true; preview(); };
  form.querySelectorAll('[data-insert]').forEach((b) => (b.onclick = () => {
    const el = lastField, v = b.dataset.insert, s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s;
    el.value = el.value.slice(0, s) + v + el.value.slice(e);
    el.focus(); el.selectionStart = el.selectionEnd = s + v.length; later();
  }));
  form.onsubmit = async (e) => { e.preventDefault(); try { await api('PUT', '/mail-template', data()); toast('Mallen är sparad'); await load(); } catch (err) { alert(err.message); } };
  $('#tpl-reset').onclick = async () => { if (!confirm('Ersätta mallen med standardtexten? Dina ändringar i mallen försvinner.')) return; await api('POST', '/mail-template/reset', { key: tplKey }); toast('Standardtexten är återställd'); await load(); };
  $('#tpl-test').onclick = async () => {
    try {
      if (form.querySelector(':invalid')) return alert('Fyll i ämne och text först.');
      await api('PUT', '/mail-template', data());
      const r = await api('POST', '/mail-template/test', { key: tplKey, adId: $('#tpl-ad').value, lang: $('#tpl-lang').value });
      toast(`Testmejl till ${r.to}: ${r.status}`); await load();
    } catch (err) { alert(err.message); }
  };
  preview();
}

// ---------- Organisationer, användare och inställningar ----------
// Bara huvudadministratören kan ändra Swish, kontaktuppgifter, e-post och användare.
function ownerOnlyNotice(what) {
  const owner = S.admins.find((a) => a.role === 'owner' && a.status === 'active');
  return `<div class="notice">
    <strong>Du är inloggad som ${esc(S.me.email)}, som är vanlig administratör.</strong> ${what} kan bara ändras av huvudadministratören.
    ${owner
      ? ` Logga ut och logga in med huvudadministratörens konto.`
      : ` Det finns ingen huvudadministratör ännu. Lägg till <code>ADMIN_EMAIL</code> och <code>ADMIN_PASSWORD</code> under <em>Environment</em> för tjänsten på Render och starta om den. Logga sedan in med de uppgifterna.`}
  </div>`;
}
const inp = (name, label, v, type = 'text', help = '', ph = '') => `<label class="field">${label}<input name="${name}" type="${type}" value="${esc(v ?? '')}" placeholder="${esc(ph)}">${help ? `<small>${help}</small>` : ''}</label>`;

// Samlar formulärfält med punktnamn (orgs.nkc.swish, smtp.host) till ett objekt.
function collect(form) {
  const d = {};
  for (const el of form.elements) {
    if (!el.name) continue;
    const v = el.type === 'checkbox' ? el.checked : el.value;
    const p = el.name.split('.');
    let o = d;
    for (let i = 0; i < p.length - 1; i++) o = o[p[i]] = o[p[i]] || {};
    o[p[p.length - 1]] = v;
  }
  return d;
}

// ---------- Givare (privatpersoner som vill synas på sidan Sponsorer) ----------
const GIFT_STATUS = { väntar: 'Väntar på gåvan', visas: 'Visas', dold: 'Dold', registrerad: 'Vill inte synas' };
let giftFilter = 'alla';
const wantsShow = (g) => g.show !== false; // äldre gåvor sparades bara om givaren ville synas
const isMonthly = (g) => g.monthly && !g.monthlyStoppedAt;
function renderGifts() {
  const FILTERS = { alla: ['Alla', () => true], synas: ['Vill synas', wantsShow], manad: ['Månadsgivare', isMonthly] };
  const list = (S.gifts || []).filter((g) => matches(g, ['name', 'email']) && (search.trim() || FILTERS[giftFilter][1](g))).sort((a, b) => (a.status === 'väntar' ? -1 : 0) - (b.status === 'väntar' ? -1 : 0) || String(b.paidAt || b.createdAt).localeCompare(String(a.paidAt || a.createdAt)));
  const waiting = (S.gifts || []).filter((g) => g.status === 'väntar').length;
  $('#view').innerHTML = `<div class="toolbar"><h1>Givare</h1><button class="btn btn-sm" id="new-gift">+ Lägg till givare</button></div>
    ${howto('gifts')}
    <p class="help">Alla som ger en gåva på sidan Ge en gåva hamnar här, med e-post och ett eget nummer, till exempel <em>branden 0012</em>, som de skriver som meddelande när de betalar. För dem som kryssat i <em>Visa mitt namn på sidan Sponsorer</em>: sök på numret, kontrollera att gåvan har kommit in och klicka <em>Gåvan har kommit – visa</em>. <strong>Månadsgivare</strong> får ett mejl en gång i månaden (texten ändras under Utskick).</p>
    <div class="filters">${Object.entries(FILTERS).map(([k, [l]]) => `<button data-gf="${k}" class="${k === giftFilter && !search.trim() ? 'on' : ''}">${l}</button>`).join('')}</div>
    ${waiting ? `<p class="notice">${waiting} givare väntar på att du kontrollerar gåvan.</p>` : ''}
    ${searchBox('Sök på referens (t.ex. 0012), namn, e-post eller belopp')}
    <div class="table-wrap">${list.length ? `<table><thead><tr><th>Referens</th><th>Namn</th><th>Till</th><th>Belopp</th><th>Datum</th><th>Status</th><th></th></tr></thead><tbody>${list.map((g) => `<tr>
      <td class="num ref">${ref(g.orderNo)}</td>
      <td><strong>${esc(g.name || 'Utan namn')}</strong>${g.email ? `<span class="sub">${esc(g.email)}</span>` : ''}${g.monthly ? `<span class="sub">${g.monthlyStoppedAt ? 'Månadsgivare – avslutad ' + esc(String(g.monthlyStoppedAt).slice(0, 10)) : '<span class="pill aktiv">Månadsgivare</span>' + (g.monthlySentAt ? ' senaste mejl ' + esc(String(g.monthlySentAt).slice(0, 10)) : '')}</span>` : ''}</td>
      <td><span class="tag tag-${g.org}">${g.org === 'nkc' ? 'NKC' : 'Hosianna'}</span><span class="sub">${g.method === 'bankgiro' ? 'Bankgiro' : g.method === 'abroad' ? 'Från utlandet' : g.method === 'swish' ? 'Swish' : 'Manuellt'}</span></td>
      <td class="num">${kr(g.amount)}</td>
      <td class="num">${new Date(g.paidAt || g.createdAt).toLocaleDateString('sv-SE')}</td>
      <td><span class="pill ${g.status === 'visas' ? 'aktiv' : g.status === 'väntar' ? 'ny' : 'utgången'}">${GIFT_STATUS[g.status] || esc(g.status)}</span></td>
      <td><div class="actions">
        ${!wantsShow(g) ? '' : g.status !== 'visas' ? `<button class="primary" data-g="visas" data-id="${g.id}">Gåvan har kommit – visa</button>` : `<button data-g="dold" data-id="${g.id}">Dölj</button>`}
        ${wantsShow(g) ? `<button data-g="edit" data-id="${g.id}">Ändra namn</button>` : ''}
        ${isMonthly(g) ? `<button data-g="stopmonthly" data-id="${g.id}">Avsluta månadsmejl</button>` : ''}
        <button class="danger" data-g="del" data-id="${g.id}">Ta bort</button>
      </div></td></tr>`).join('')}</tbody></table>` : '<p class="empty">Inga givare ännu.</p>'}</div>`;
  bindSearch(renderGifts); bindHowto();
  document.querySelectorAll('[data-gf]').forEach((b) => (b.onclick = () => { giftFilter = b.dataset.gf; search = ''; renderGifts(); }));
  $('#new-gift').onclick = () => openForm({
    title: 'Lägg till givare', json: true, submitLabel: 'Lägg till',
    fields: [{ name: 'name', label: 'Namn som visas', required: true }, { name: 'org', label: 'Gåva till', type: 'select', value: 'hosianna', options: ORG_OPTS }, { name: 'amount', label: 'Belopp (kr, visas inte på sidan)', type: 'number', value: '' }],
    submit: async (d) => { await api('POST', '/gifts', d); toast('Givaren visas nu på sidan Sponsorer'); load(); },
  });
  document.querySelectorAll('[data-g]').forEach((b) => (b.onclick = async () => {
    const g = S.gifts.find((x) => x.id === b.dataset.id);
    try {
      if (b.dataset.g === 'edit') { const name = prompt('Namn som visas på sidan Sponsorer', g.name); if (name == null || !name.trim()) return; await api('PUT', '/gifts/' + g.id, { name: name.trim() }); }
      else if (b.dataset.g === 'stopmonthly') { if (!confirm(`Avsluta månadsmejlen till ${g.email}?`)) return; await api('PUT', '/gifts/' + g.id, { monthly: false }); }
      else if (b.dataset.g === 'del') { if (!confirmDel(`givaren ${g.name || g.email}`)) return; await api('DELETE', '/gifts/' + g.id); }
      else await api('PUT', '/gifts/' + g.id, { status: b.dataset.g });
      toast('Sparat'); load();
    } catch (e) { alert(e.message); }
  }));
}

function renderOrgs() {
  const s = S.settings;
  if (!isOwner()) {
    $('#view').innerHTML = `<div class="toolbar"><h1>Organisationer</h1></div>${ownerOnlyNotice('Swishnummer, bankgiro och kontaktuppgifter')}
      <div class="cards">${['hosianna', 'nkc'].map((k) => { const o = s.orgs[k]; return `<div class="card"><div class="card-body"><h3>${esc(o.name)}</h3>
        <p class="sub">Swish: ${esc(o.swish || '–')}<br>Bankgiro: ${esc(o.bankgiro || '–')}<br>${esc(o.email)}<br>${esc(o.address)}</p></div></div>`; }).join('')}</div>`;
    return;
  }
  const orgPanel = (k) => {
    const o = s.orgs[k], n = (f) => `orgs.${k}.${f}`;
    return `<div class="panel"><h2>${esc(ORG_NAMES[k])}</h2>
      <h3>Gåvor och betalning</h3>
      <div class="grid-3">${inp(n('swish'), 'Swishnummer', o.swish, 'text', 'Visas i sidfoten och används för QR-koderna för gåvor och annonser.', '123 456 78 90')}${inp(n('bankgiro'), 'Bankgiro', o.bankgiro, 'text', 'Visas på sidan Ge en gåva.', '123-4567')}${inp(n('orgNumber'), 'Organisationsnummer', o.orgNumber)}</div>
      <label class="field">Bankuppgifter för gåvor från utlandet<textarea name="${n('international')}" rows="5" placeholder="Account holder: …&#10;IBAN: …&#10;BIC: …">${esc(o.international || '')}</textarea><small>Visas när någon väljer <em>From abroad</em> på den engelska versionen av sidan Ge en gåva (knappen <em>Ge från utlandet</em> leder dit), och i mejlet till givaren. Är uppgifterna bara ifyllda för den ena organisationen används de för båda. Skriv en uppgift per rad, till exempel <em>IBAN: SE03…</em>.</small></label>
      <h3>Kontakt</h3>
      <div class="grid-2">${inp(n('email'), 'E-post för kontakt', o.email, 'email', 'Visas i sidfoten och på organisationens sida.')}${inp(n('address'), 'Adress', o.address)}</div>
      <h3>Länkar (visas som ikoner)</h3>
      <div class="grid-3">${inp(n('website'), 'Egen hemsida', o.website, 'url')}${inp(n('facebook'), 'Facebook', o.facebook, 'url')}${inp(n('instagram'), 'Instagram', o.instagram, 'url')}</div>
      ${inp(n('name'), 'Namn som visas', o.name)}
    </div>`;
  };
  $('#view').innerHTML = `<div class="toolbar"><h1>Organisationer</h1></div>
    <p class="help">Uppgifterna visas i sidfoten, på respektive organisations flik och vid annonsbeställning. Lämna ett fält tomt för att dölja det.</p>
    <form id="org-form">${orgPanel('hosianna')}${orgPanel('nkc')}<button class="btn" type="submit">Spara</button></form>`;
  $('#org-form').onsubmit = async (e) => {
    e.preventDefault();
    try { await api('PUT', '/settings', collect(e.target)); toast('Uppgifterna är sparade'); load(); } catch (err) { alert(err.message); }
  };
}

function renderUsers() {
  const pending = S.admins.filter((a) => a.status === 'pending');
  const active = S.admins.filter((a) => a.status === 'active');
  $('#view').innerHTML = `<div class="toolbar"><h1>Användare</h1>${isOwner() ? '<button class="btn btn-sm" id="add-admin">+ Lägg till användare</button>' : ''}</div>
    ${isOwner()
      ? '<p class="help">Det går inte att ansöka om konto. Bara du som huvudadministratör lägger till användare här. Ge personen e-postadressen och ett tillfälligt lösenord, eller be hen klicka på <em>Glömt lösenordet?</em> på inloggningssidan och välja ett eget.</p>'
      : ownerOnlyNotice('Användare')}
    ${isOwner() && pending.length ? `<div class="panel"><h2>Väntar på godkännande (${pending.length})</h2><div class="table-wrap"><table><tbody>${pending.map((a) => `<tr>
      <td><strong>${esc(a.name || a.email)}</strong><span class="sub">${esc(a.email)} · ansökte ${new Date(a.createdAt).toLocaleDateString('sv-SE')}</span>${a.message ? `<span class="sub">”${esc(a.message)}”</span>` : ''}</td>
      <td><div class="actions"><button class="primary" data-approve="${a.id}">Godkänn</button><button class="danger" data-deladm="${a.id}" data-what="ansökan">Avslå</button></div></td></tr>`).join('')}</tbody></table></div></div>` : ''}
    <div class="table-wrap"><table><thead><tr><th>E-post</th><th>Namn</th><th>Roll</th><th></th></tr></thead><tbody>${active.map((a) => `<tr>
      <td>${esc(a.email)}${a.id === S.me.id ? ' <span class="sub" style="display:inline">– du</span>' : ''}</td>
      <td>${esc(a.name || '')}</td>
      <td>${a.role === 'owner' ? '<span class="pill aktiv">Huvudadministratör</span>' : 'Administratör'}</td>
      <td><div class="actions">${a.id === S.me.id ? '<button id="pw">Byt lösenord</button>' : isOwner() ? `<button class="danger" data-deladm="${a.id}" data-what="användaren">Ta bort</button>` : ''}</div></td></tr>`).join('')}</tbody></table></div>`;
  bindAdmins();
}

function renderSettings() {
  const s = S.settings;
  if (!isOwner()) {
    $('#view').innerHTML = `<div class="toolbar"><h1>Inställningar</h1></div>${ownerOnlyNotice('Webbplatsens inställningar')}
      <p><button class="btn btn-ghost btn-sm" id="pw">Byt mitt lösenord</button></p>`;
    bindAdmins();
    return;
  }
  $('#view').innerHTML = `<div class="toolbar"><h1>Inställningar</h1></div>
  <p class="help">Swish, kontaktuppgifter och sociala medier finns under fliken <a href="#orgs">Organisationer</a>. Användare finns under <a href="#users">Användare</a>.</p>
  <form id="set-form">
    <div class="panel"><h2>Webbplatsen</h2>
      <div class="grid-2">${inp('siteName', 'Namn (svenska)', s.siteName)}${inp('siteName_en', 'Namn (engelska)', s.siteName_en)}</div>
      <div class="grid-2">${inp('tagline', 'Slogan (svenska)', s.tagline)}${inp('tagline_en', 'Slogan (engelska)', s.tagline_en)}</div>
      ${inp('baseUrl', 'Webbplatsens adress', s.baseUrl, 'url', 'T.ex. https://efterbranden.se – används i mejl och delningslänkar. Lämna tomt för att använda adressen besökaren har.')}
      ${inp('enDomains', 'Engelska domäner', s.enDomains || '', 'text', 'Besökare på de här adresserna får engelska från början, alla andra svenska. Skriv bara domänen, flera skiljs med komma, t.ex. rebuildgnarp.com. Domänerna måste också vara kopplade till webbhotellet. Besökaren kan alltid byta språk själv.')}
      <div class="grid-3">${inp('slideSeconds', 'Sekunder per annons i bildspelet', s.slideSeconds, 'number')}</div>
      <label class="check"><input type="checkbox" name="showTierLabel" ${s.showTierLabel ? 'checked' : ''}> Visa paketnamnet (Baspaket, Mellanpaket, Stora paketet) under varje företag på sidan Sponsorer</label>
      <label class="check"><input type="checkbox" name="showGallery" ${s.showGallery ? 'checked' : ''}> Visa galleriet: fliken Galleri och före/efter-bilderna på sidorna Hosiannaskolan och NKC</label>
    </div>
    <div class="panel"><h2>Beställningar</h2>
      ${inp('notifyEmail', 'E-post för nya beställningar', s.notifyEmail, 'email', 'Hit skickas ett mejl med länk till admin varje gång ett företag beställer, så att du vet att något ska hanteras. Lämna tomt för att skicka till huvudadministratören. Är det samma adress som E-post till ekonomi skickas bara mejlet till ekonomi.')}
      ${inp('economyEmail', 'E-post till ekonomi', s.economyEmail, 'email', 'Hit skickas uppgifterna och beställningsnumret vid varje annonsbeställning med faktura, så att fakturan kan skapas i bokföringssystemet, och mejlet Kontrollera inbetalning vid Swish-annonser och gåvor som ska synas. Texterna ändras under Utskick. Lämna tomt för att inte skicka.')}
      <div class="grid-3">${inp('invoiceDueDays', 'Betalningsvillkor faktura (dagar)', s.invoiceDueDays, 'number')}${inp('recurringMonths', 'Flergångsstödjare – stödmejl var x:e månad', s.recurringMonths || 6, 'number', 'Första mejlet x månader efter startdatum, sedan x månader efter förra mejlet.')}</div>
    </div>
    <div class="panel"><h2>E-post (SMTP)</h2>
      ${S.demo ? '<p class="notice">I testversionen skickas inga mejl och e-postinställningarna kan inte ändras.</p>' : ''}
      <p class="help">Krävs för att mejl ska skickas. Uppgifterna får ni från er e-postleverantör (t.ex. Microsoft 365, Google Workspace, One.com, Loopia).</p>
      <div class="grid-3">${inp('smtp.host', 'Server', s.smtp.host, 'text', '', 'smtp.office365.com')}${inp('smtp.port', 'Port', s.smtp.port, 'number')}${inp('smtp.from', 'Avsändare', s.smtp.from, 'email')}</div>
      <div class="grid-2">${inp('smtp.user', 'Användarnamn', s.smtp.user).replace('<input ', '<input autocomplete="off" ')}${inp('smtp.pass', 'Lösenord', s.smtp.pass, 'password').replace('<input ', '<input autocomplete="new-password" ')}</div>
      <label class="check"><input type="checkbox" name="smtp.secure" ${s.smtp.secure ? 'checked' : ''}> Använd SSL (port 465)</label>
      <button type="button" class="btn btn-ghost btn-sm" id="test-mail" ${S.demo ? 'disabled' : ''}>Skicka testmejl till mig</button>
    </div>
    <button class="btn" type="submit">Spara inställningar</button>
  </form>
  <div class="panel"><h2>Texter från GitHub</h2>
    <p class="help">Texterna och dagboksinläggen i mappen <code>innehall/</code> i GitHub läses in automatiskt när webbplatsen startar första gången. Har ni ändrat dem i GitHub efter det kan du läsa in dem här.</p>
    <p class="help">Just nu finns filer för: ${S.content.pages.length ? S.content.pages.map((p) => esc(PAGE_NAMES[p] || p)).join(', ') : 'inga sidor'} och ${S.content.posts} dagboksinlägg.</p>
    <p class="notice">Sidorna som har en fil ersätts helt, även texter som ändrats här i admin. Inlägg från filerna läggs till eller uppdateras. Inlägg som skrivits i admin påverkas inte.</p>
    <button type="button" class="btn btn-ghost btn-sm" id="content-import">Läs in texterna från innehall/</button>
  </div>`;
  $('#content-import').onclick = async () => {
    if (!confirm('Läsa in texterna från innehall/? Sidorna som har en fil ersätts, även ändringar som gjorts i admin.')) return;
    try {
      const r = await api('POST', '/content/import', {});
      toast(`Inläst: ${r.report.pages.length} sidor och ${r.report.posts} inlägg`);
      if (r.report.errors.length) alert('Några saker kunde inte läsas in:\n\n' + r.report.errors.join('\n'));
      load();
    } catch (err) { alert(err.message); }
  };
  $('#set-form').onsubmit = async (e) => {
    e.preventDefault();
    try { await api('PUT', '/settings', collect(e.target)); toast('Inställningarna är sparade'); load(); } catch (err) { alert(err.message); }
  };
  // Testmejlet använder det som står i rutorna, så man kan prova innan man sparar.
  $('#test-mail').onclick = async () => { try { const r = await api('POST', '/test-mail', { smtp: collect($('#set-form')).smtp }); if (r.ok) toast('Testmejlet är skickat till din e-postadress'); else alert('Testmejlet kunde inte skickas:\n\n' + r.status); } catch (e) { alert(e.message); } };
}

function bindAdmins() {
  $('#add-admin')?.addEventListener('click', () => openForm({ title: 'Ny användare (administratör)', json: true, submitLabel: 'Lägg till', fields: [
    { name: 'name', label: 'Namn' },
    { name: 'email', label: 'E-post *', type: 'email', required: true },
    { name: 'password', label: 'Tillfälligt lösenord (minst 10 tecken) *', type: 'password', required: true, help: 'Ge lösenordet till personen, som kan byta det efter inloggning.' },
  ], submit: (d) => api('POST', '/admins', d) }));
  $('#pw')?.addEventListener('click', () => openForm({ title: 'Byt lösenord', json: true, fields: [
    { name: 'current', label: 'Nuvarande lösenord', type: 'password', required: true },
    { name: 'password', label: 'Nytt lösenord (minst 10 tecken)', type: 'password', required: true },
  ], submit: (d) => api('PUT', '/admins/me/password', d) }));
  document.querySelectorAll('[data-approve]').forEach((b) => (b.onclick = async () => {
    try { await api('POST', `/admins/${b.dataset.approve}/approve`); toast('Godkänd – personen kan nu logga in'); load(); } catch (e) { alert(e.message); }
  }));
  document.querySelectorAll('[data-deladm]').forEach((b) => (b.onclick = async () => {
    if (!confirmDel(b.dataset.what)) return;
    try { await api('DELETE', '/admins/' + b.dataset.deladm); load(); } catch (e) { alert(e.message); }
  }));
}


load();

// ---------- Hjälp ----------
// Kort handledning för administratörer. Håll texterna korta och uppdatera dem när något ändras.
const HELP = [
  ['Det här gör du oftast', `
    <ol>
      <li>Du får ett mejl när ett företag beställer ett paket eller när en givare vill synas på sidan Sponsorer. Siffrorna på flikarna <a href="#ads">Annonser</a> och <a href="#gifts">Givare</a> visar hur många som väntar.</li>
      <li>Titta i banken eller i Swish efter meddelandet, till exempel <strong>branden 0012</strong>.</li>
      <li>Sök på <strong>0012</strong> i sökrutan under Annonser eller Givare.</li>
      <li>Har pengarna kommit? Klicka <em>Betald – publicera</em> (företag) eller <em>Gåvan har kommit – visa</em> (givare). Då syns de direkt på webbplatsen.</li>
    </ol>`],
  ['Referensnummer – så hittar du rätt betalning', `
    <p>Företag som köper ett paket och givare som vill synas får ett eget nummer, till exempel <strong>branden 0012</strong>. Samma nummer står i beställningen, i Swish-meddelandet och på bankgiro/överföring, och i mejlen till ekonomi.</p>
    <p>Vanliga gåvor från personer som inte vill synas har bara meddelandet <strong>branden</strong>. De behöver du inte göra något med.</p>
    <p>Saknas numret i betalningen? Sök på namn, företag eller belopp i stället.</p>`],
  ['Annonser och sponsorer (företag)', `
    <ul>
      <li><strong>Ny</strong> – beställd men inte betald. Syns inte på webbplatsen.</li>
      <li><strong>Betald – publicera</strong> – annonsen syns direkt. Den dagen blir startdag.</li>
      <li><strong>Avslutad</strong> – annonsen syns inte längre. Välj det under <em>Redigera</em> om ni vill ta ner en annons. Annonser har ingen slutdag.</li>
      <li><strong>Avböjd</strong> – för beställningar ni inte vill ta emot.</li>
      <li><em>Lägg till annons manuellt</em> – för företag som har betalat på annat sätt.</li>
    </ul>
    <p><strong>Baspaket</strong> visar företagsnamnet på sidan Sponsorer. <strong>Mellanpaket</strong> visar loggan där. <strong>Stora paketet</strong> visar loggan även i bildspelet på startsidan, med länkar. Den som betalat senast står först.</p>`],
  ['Faktura', `
    <ol>
      <li>Fakturor skapas i bokföringssystemet, inte här. Vid varje beställning får ekonomi ett mejl med företagsnamn, org.nr, kontaktuppgifter och referens.</li>
      <li>Skriv referensen, till exempel <strong>branden 0012</strong>, på fakturan så att betalningen går att matcha.</li>
      <li>När pengarna har kommit: klicka <em>Betald – publicera</em>.</li>
    </ol>
    <p>Paketen är momsfria. Ekonomis e-postadress ändrar du under <a href="#settings">Inställningar</a>.</p>`],
  ['Givare (privatpersoner)', `
    <ul>
      <li><strong>Väntar</strong> – givaren har valt att synas men gåvan är inte kontrollerad.</li>
      <li><strong>Gåvan har kommit – visa</strong> – namnet syns på sidan Sponsorer. Beloppet visas aldrig.</li>
      <li><strong>Dölj</strong> eller <strong>Ta bort</strong> – om någon ångrar sig eller om gåvan aldrig kom.</li>
      <li><em>Lägg till givare</em> – för någon som gett på annat sätt och vill synas.</li>
    </ul>`],
  ['Flergångsstödjare och stödmejl', `
    <p>Företag som kryssar i <em>flergångsstödjare</em> får ett hjärta vid loggan. Sex månader efter att annonsen publicerades får de ett mejl med en länk där de själva väljer belopp för nästa stöd. Sedan kommer ett nytt mejl var sjätte månad, tills de har stöttat igen.</p>
    <p>I annonslistan står status för stödmejlet (skickat, misslyckades eller ej skickat än) och när nästa går. Misslyckas ett mejl, till exempel för att e-postservern inte är inställd, räknas det inte som skickat och sidan försöker igen nästa dygn. Med <em>Skicka stödmejl nu</em> skickar du det direkt. Texten i mejlet ändrar du under <a href="#mail">Utskick</a>. Där ser du också alla mejl som har skickats.</p>`],
  ['Dagbok, bildspel, galleri och texter', `
    <ul>
      <li><a href="#posts">Dagbok</a> – inlägg på startsidan. Bocka ur <em>Publicerad</em> för att spara ett utkast.</li>
      <li><a href="#hero">Bildspel</a> – bilderna överst på startsidan. Liggande bilder blir bäst.</li>
      <li><a href="#gallery">Galleri</a> – före- och efterbilder som man drar mellan.</li>
      <li><a href="#sections">Texter</a> – texterna på sidorna. Tom rad = nytt stycke, <code>**fet**</code> = fetstil.</li>
    </ul>
    <p>Allt kan skrivas på engelska också. Öppna rutan <em>Engelska</em> i formuläret. Lämnar du den tom visas den svenska texten.</p>`],
  ['Paket, organisationer och inställningar', `
    <ul>
      <li><a href="#packages">Paket &amp; priser</a> – namn, frånpris och beskrivning för paketen.</li>
      <li><a href="#orgs">Organisationer</a> – Swish, bankgiro, organisationsnummer, kontaktuppgifter och bankuppgifter för utlandet.</li>
      <li><a href="#settings">Inställningar</a> – vem som får mejl om nya beställningar, betalningsvillkor, e-postserver (SMTP) med mera.</li>
      <li><a href="#users">Användare</a> – lägg till eller ta bort administratörer. Den som glömt sitt lösenord klickar på <em>Glömt lösenordet?</em> vid inloggningen.</li>
    </ul>
    <p>Organisationer, Inställningar och Användare kan bara huvudadministratören ändra.</p>`],
  ['Bra att veta', `
    <ul>
      <li>Ändringar syns direkt på webbplatsen. Öppna sidan i ett nytt fönster för att kontrollera.</li>
      <li>Mejl skickas bara när e-postservern (SMTP) är inställd under Inställningar.</li>
      <li>Byt ditt eget lösenord under <a href="#users">Användare</a>.</li>
      <li>Något som inte fungerar? Skriv ner vad du gjorde och vad som hände, och skicka det till den som sköter webbplatsen.</li>
    </ul>`],
];
// ---------- Statistik ----------
let statDays = 30;
const STAT_PAGE_NAMES = { '/': 'Startsidan', '/hosiannaskolan': 'Hosiannaskolan', '/nkc': 'Nordanstigs Kristna Center', '/annonser': 'Bli sponsor (annonser)', '/sponsorer': 'Sponsorer', '/sponsors': 'Sponsorer (engelska)', '/ge': 'Ge en gåva', '/galleri': 'Galleri' };
function pageName(p) {
  if (STAT_PAGE_NAMES[p]) return STAT_PAGE_NAMES[p];
  const m = p.match(/^\/dagbok\/(.+)$/);
  if (m) { const post = (S.posts || []).find((x) => x.id === m[1]); return 'Dagbok: ' + (post ? post.title : m[1]); }
  return p;
}
async function renderStats() {
  const v = $('#view');
  v.innerHTML = '<div class="toolbar"><h1>Statistik</h1></div><p class="muted">Hämtar…</p>';
  let st;
  try { st = await api('GET', '/stats?days=' + statDays); } catch (e) { v.innerHTML += `<p class="err">${esc(e.message)}</p>`; return; }
  if (tab !== 'stats') return;
  const sum = (k, n) => st.days.slice(-n).reduce((a, d) => a + d[k], 0);
  const max = Math.max(1, ...st.days.map((d) => d.views));
  const short = (d) => d.slice(5).replace('-', '/');
  const list = (rows, name) => rows.length ? `<table class="stat-table">${rows.map((r) => `<tr><td>${esc(name(r.key))}</td><td class="num">${r.n}</td></tr>`).join('')}</table>` : '<p class="muted">Inget ännu.</p>';
  v.innerHTML = `<div class="toolbar"><h1>Statistik</h1>
      <label class="field stat-period">Period <select id="stat-days">${[[7, 'Senaste 7 dagarna'], [30, 'Senaste 30 dagarna'], [90, 'Senaste 90 dagarna'], [365, 'Senaste året']].map(([n, l]) => `<option value="${n}" ${n === statDays ? 'selected' : ''}>${l}</option>`).join('')}</select></label></div>
    <p class="help">Räknar besök på de publika sidorna. Inga kakor och ingen extern tjänst används. Admins som är inloggade, sökmotorer och andra robotar räknas inte. <strong>Besökare</strong> är ungefärligt antal personer per dag (samma person räknas igen nästa dag). <strong>Besök</strong> är besökarna för varje dag i perioden ihop. <strong>Sidvisningar</strong> är antal öppnade sidor.${st.since ? ' Statistiken började räknas ' + esc(st.since) + '.' : ''}</p>
    <div class="stat-cards">
      <div class="stat-card"><span>Besökare i dag</span><strong>${sum('visitors', 1)}</strong></div>
      <div class="stat-card"><span>Besök, perioden</span><strong>${sum('visitors', statDays)}</strong></div>
      <div class="stat-card"><span>Sidvisningar, perioden</span><strong>${sum('views', statDays)}</strong></div>
    </div>
    <h2>Per dag</h2>
    <div class="stat-chart" role="img" aria-label="Sidvisningar och besökare per dag">${st.days.map((d) => `<div class="stat-bar" title="${d.date}: ${d.visitors} besökare, ${d.views} sidvisningar"><div class="bar-v" style="height:${(d.views / max) * 100}%"><div class="bar-u" style="height:${d.views ? (d.visitors / d.views) * 100 : 0}%"></div></div></div>`).join('')}</div>
    <div class="stat-axis"><span>${short(st.days[0].date)}</span><span>${short(st.days[st.days.length - 1].date)}</span></div>
    <p class="stat-legend"><span class="key key-u"></span> Besökare <span class="key key-v"></span> Sidvisningar · Håll muspekaren över en stapel för siffrorna.</p>
    <div class="stat-cols">
      <section><h2>Mest besökta sidor</h2>${list(st.pages, pageName)}</section>
      <section><h2>Kom från</h2><p class="help">Andra webbplatser som besökarna klickade sig vidare från, t.ex. Facebook. Den som skriver adressen själv syns inte här.</p>${list(st.referrers, (k) => k)}</section>
    </div>`;
  $('#stat-days').onchange = (e) => { statDays = +e.target.value; renderStats(); };
}

function renderHelp() {
  $('#view').innerHTML = `<div class="toolbar"><h1>Hjälp – så administrerar du webbplatsen</h1></div>
    <p class="help">Korta instruktioner. Klicka på en rubrik för att läsa mer.</p>
    <div class="help-list">${HELP.map(([title, html], i) => `<details class="help-item"${i === 0 ? ' open' : ''}><summary>${esc(title)}</summary><div class="help-body">${html}</div></details>`).join('')}</div>`;
}
