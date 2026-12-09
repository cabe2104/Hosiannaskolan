// Texter i gränssnittet på svenska och engelska. Innehåll som administratörer
// skriver har egna engelska fält (t.ex. heading_en) och faller tillbaka på svenska.
const STR = {
  sv: {
    nav_diary: 'Dagbok', nav_ads: 'Annonser', nav_gallery: 'Galleri', nav_hosianna: 'Hosiannaskolan', nav_nkc: 'Nordanstigs Kristna Center',
    menu: 'Meny', lang_switch: 'English', lang_code: 'EN',
    demo_banner: 'Testversion. Inga betalningar görs och inga mejl skickas. Prova adminpanelen på /admin – användare',
    password: 'lösenord',
    sponsors: 'Företag som stödjer oss', become_sponsor: 'Bli en av dem →', your_ad_here: 'Er annons här?', your_ad_here_text: 'Stöd återuppbyggnaden och syns för alla som följer arbetet.',
    advertise_cta: 'Köp en annonsplats', from: 'från', visit_site: 'Besök webbplatsen', supports: 'Stödjer', prev: 'Föregående', next: 'Nästa', pause: 'Pausa bildspelet', play: 'Spela bildspelet',
    all: 'Alla', diary_entries: 'Dagboksinlägg', no_posts: 'Inga inlägg ännu.', no_images: 'Inga bilder ännu.', read_more: 'Läs mer',
    share: 'Dela', copy_link: 'Kopiera länk', share_more: 'Dela…', link_copied: 'Länken är kopierad.',
    ig_copied_share: 'Texten är kopierad – klistra in den som bildtext i Instagram.',
    ig_downloaded: 'Bilden är nedladdad och texten kopierad. Skapa ett inlägg i Instagram, välj bilden och klistra in texten.',
    ig_noimage: 'Texten är kopierad. Instagram kräver en bild – lägg till en bild på inlägget för bästa resultat.',
    before: 'Före', after: 'Efter', compare: 'Jämför före och efter',
    gift_choose_org: 'Vem vill du stödja?', gift_amount: 'Belopp', gift_other: 'Annat belopp', gift_show_qr: 'Visa Swish-kod', gift_scan: 'Skanna koden med Swish-appen, eller betala manuellt:', gift_msg: 'Gåva', open_swish: 'Öppna Swish', gift_no_swish: 'Swishnummer är inte klart ännu. Kontakta oss så hjälper vi dig.', gift_bg: 'Du kan också sätta in en gåva på bankgiro', gift_thanks: 'Tack för din gåva!', gift_both: 'Vill du ge till båda? Gör en gåva till var och en.', raised_of: '{r} av {g}', raised_updated: 'Uppdaterat {d}', fundraising: 'Insamlingen', give_now: 'Ge en gåva', nav_give: 'Ge en gåva',
    support_us: 'Stöd oss', give_gift: 'Ge en gåva', swish: 'Swish', bankgiro: 'Bankgiro', website: 'Webbplats', contact: 'Kontakt', org_nr: 'Org.nr',
    news_from: 'Nyheter från', images: 'Bilder', back_to: 'Tillbaka till',
    step_org: 'Vem vill ni stödja?', step_period: 'Välj period', step_ad: 'Er annons', step_contact: 'Kontaktperson', step_payment: 'Betalning',
    start_date: 'Önskat startdatum', company: 'Företagsnamn', ad_text: 'Kort annonstext (valfritt)', ad_text_ph: 'T.ex. ”Bygg & renovering i Nordanstig”',
    logo: 'Logotyp (PNG/JPG, valfritt)', logo_keep: ' – lämna tomt för att behålla nuvarande', name: 'Namn', phone: 'Telefon', email: 'E-post',
    email_help: 'Hit skickar vi bekräftelse och en påminnelse innan annonsen går ut.',
    pay_swish_to: 'Betala direkt till', swish_missing: 'Swishnummer saknas än – välj faktura', invoice: 'Faktura', invoice_terms: 'För företag, {d} dagar netto',
    org_number_req: 'Organisationsnummer', your_ref: 'Er referens', invoice_address: 'Fakturaadress',
    to_pay: 'Att betala', send_order: 'Skicka beställning',
    order_note: 'Annonsen publiceras när betalningen är registrerad. Den tas automatiskt bort när perioden är slut – vi mejlar er innan dess så att ni kan förlänga.',
    renewing: 'Ni förlänger annonsen för {c}. Den nya perioden börjar när nuvarande period slutar ({d}).',
    err_package: 'Välj en annonsperiod.', err_required: 'Fyll i företagsnamn och kontaktperson.', err_email: 'Ange en giltig e-postadress.',
    err_invoice: 'För faktura behövs organisationsnummer (XXXXXX-XXXX) och fakturaadress.', err_logo: 'Logotypen kunde inte läsas. Prova en PNG eller JPG.', err_no_swish: 'Den valda organisationen tar inte emot Swish än. Välj faktura.',
    thanks: 'Tack för ert stöd!', order_received: 'Beställning #{n} är mottagen. En bekräftelse har skickats till {e}.',
    period: 'Period', amount: 'Belopp', supporting: 'Stödjer',
    pay_with_swish: 'Betala med Swish', scan_qr: 'Skanna QR-koden i Swish-appen, eller betala manuellt:', number: 'Nummer', message: 'Meddelande',
    invoice_text: 'Vi skickar en faktura till {c} (org.nr {o}). Betalningsvillkor {d} dagar.', to_start: '← Till startsidan',
    not_found: 'Sidan finns inte', invalid_link: 'Länken är ogiltig', invalid_link_text: 'Förlängningslänken hittades inte.', new_order: 'Gör en ny beställning',
    ad_word: 'Annons', fire_images: 'Bilder från branden',
  },
  en: {
    nav_diary: 'Diary', nav_ads: 'Advertise', nav_gallery: 'Gallery', nav_hosianna: 'Hosiannaskolan', nav_nkc: 'Nordanstigs Kristna Center',
    menu: 'Menu', lang_switch: 'Svenska', lang_code: 'SV',
    demo_banner: 'Test version. No payments are made and no emails are sent. Try the admin panel at /admin – user',
    password: 'password',
    sponsors: 'Companies supporting us', become_sponsor: 'Become one of them →', your_ad_here: 'Your ad here?', your_ad_here_text: 'Support the rebuilding and be seen by everyone following the work.',
    advertise_cta: 'Buy an ad space', from: 'from', visit_site: 'Visit website', supports: 'Supports', prev: 'Previous', next: 'Next', pause: 'Pause slideshow', play: 'Play slideshow',
    all: 'All', diary_entries: 'Diary entries', no_posts: 'No entries yet.', no_images: 'No images yet.', read_more: 'Read more',
    share: 'Share', copy_link: 'Copy link', share_more: 'Share…', link_copied: 'The link has been copied.',
    ig_copied_share: 'The text has been copied – paste it as the caption in Instagram.',
    ig_downloaded: 'The image has been downloaded and the text copied. Create a post in Instagram, choose the image and paste the text.',
    ig_noimage: 'The text has been copied. Instagram needs an image – add one to the entry for the best result.',
    before: 'Before', after: 'After', compare: 'Compare before and after',
    gift_choose_org: 'Who do you want to support?', gift_amount: 'Amount', gift_other: 'Other amount', gift_show_qr: 'Show Swish code', gift_scan: 'Scan the code in the Swish app, or pay manually:', gift_msg: 'Gift', open_swish: 'Open Swish', gift_no_swish: 'The Swish number is not ready yet. Contact us and we will help you.', gift_bg: 'You can also give by bank giro', gift_thanks: 'Thank you for your gift!', gift_both: 'Want to give to both? Make a gift to each of them.', raised_of: '{r} of {g}', raised_updated: 'Updated {d}', fundraising: 'Fundraising', give_now: 'Give a gift', nav_give: 'Give a gift',
    support_us: 'Support us', give_gift: 'Give a gift', swish: 'Swish', bankgiro: 'Bankgiro', website: 'Website', contact: 'Contact', org_nr: 'Org. no.',
    news_from: 'News from', images: 'Images', back_to: 'Back to',
    step_org: 'Who do you want to support?', step_period: 'Choose a period', step_ad: 'Your ad', step_contact: 'Contact person', step_payment: 'Payment',
    start_date: 'Preferred start date', company: 'Company name', ad_text: 'Short ad text (optional)', ad_text_ph: 'E.g. “Building & renovation in Nordanstig”',
    logo: 'Logo (PNG/JPG, optional)', logo_keep: ' – leave empty to keep the current one', name: 'Name', phone: 'Phone', email: 'Email',
    email_help: 'We send the confirmation here, and a reminder before the ad expires.',
    pay_swish_to: 'Pay directly to', swish_missing: 'No Swish number yet – choose invoice', invoice: 'Invoice', invoice_terms: 'For companies, {d} days net',
    org_number_req: 'Company registration number', your_ref: 'Your reference', invoice_address: 'Invoice address',
    to_pay: 'Amount due', send_order: 'Place order',
    order_note: 'The ad is published once payment is registered. It is removed automatically when the period ends – we email you beforehand so that you can extend it.',
    renewing: 'You are extending the ad for {c}. The new period starts when the current one ends ({d}).',
    err_package: 'Choose an ad period.', err_required: 'Fill in company name and contact person.', err_email: 'Enter a valid email address.',
    err_invoice: 'An invoice requires a Swedish company registration number (XXXXXX-XXXX) and an invoice address.', err_logo: 'The logo could not be read. Try a PNG or JPG.', err_no_swish: 'The chosen organisation does not accept Swish yet. Choose invoice.',
    thanks: 'Thank you for your support!', order_received: 'Order #{n} has been received. A confirmation has been sent to {e}.',
    period: 'Period', amount: 'Amount', supporting: 'Supporting',
    pay_with_swish: 'Pay with Swish', scan_qr: 'Scan the QR code in the Swish app, or pay manually:', number: 'Number', message: 'Message',
    invoice_text: 'We will send an invoice to {c} (reg. no. {o}). Payment terms {d} days.', to_start: '← Back to the front page',
    not_found: 'Page not found', invalid_link: 'Invalid link', invalid_link_text: 'The renewal link could not be found.', new_order: 'Place a new order',
    ad_word: 'Ad', fire_images: 'Images from the fire',
  },
};

const MONTHS = {
  sv: ['januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december'],
  en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
};

function t(lang, key, vars = {}) {
  const s = STR[lang]?.[key] ?? STR.sv[key] ?? key;
  return s.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? '');
}
// Lokaliserat fält: obj.heading_en om engelska och ifyllt, annars obj.heading.
const L = (lang, obj, field) => (lang === 'en' && obj?.[field + '_en']) || obj?.[field] || '';
function fmtDate(lang, d) {
  if (!d) return '';
  const x = new Date(d);
  return lang === 'en' ? `${x.getDate()} ${MONTHS.en[x.getMonth()]} ${x.getFullYear()}` : `${x.getDate()} ${MONTHS.sv[x.getMonth()]} ${x.getFullYear()}`;
}

module.exports = { t, L, fmtDate, STR };
