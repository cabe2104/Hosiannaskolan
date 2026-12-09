// Meny på mobil
const toggle = document.querySelector('.nav-toggle');
if (toggle) toggle.addEventListener('click', () => {
  const nav = document.getElementById('nav');
  const open = nav.classList.toggle('open');
  toggle.setAttribute('aria-expanded', open);
});

// Före/efter-reglage
document.querySelectorAll('.compare input[type=range]').forEach((r) => {
  r.addEventListener('input', () => r.closest('.compare').style.setProperty('--pos', r.value + '%'));
});

// Beställningsformulär: summa + fakturafält
const form = document.querySelector('.order-form');
if (form) {
  const sum = form.querySelector('.sum-price');
  const inv = form.querySelector('.invoice-fields');
  const update = () => {
    const p = form.querySelector('input[name=packageId]:checked');
    sum.textContent = p ? Number(p.dataset.price).toLocaleString('sv-SE') + ' kr' : '–';
    const faktura = form.querySelector('input[name=payment]:checked')?.value === 'faktura';
    inv.hidden = !faktura;
    inv.querySelectorAll('input[name=orgNumber], textarea').forEach((el) => (el.required = faktura));
  };
  form.addEventListener('change', update);
  update();
}

// Dela dagboksinlägg
const share = document.querySelector('.share');
if (share) {
  const { url, title, text, image } = share.dataset;
  const hint = document.querySelector('.share-hint');
  const say = (m) => { hint.textContent = m; hint.hidden = false; };
  const native = share.querySelector('.js-native-share');
  if (navigator.share) {
    native.hidden = false;
    native.addEventListener('click', () => navigator.share({ title, text: title, url }).catch(() => {}));
  }
  share.querySelector('.js-copy').addEventListener('click', async () => {
    await navigator.clipboard.writeText(url); say('Länken är kopierad.');
  });
  // Instagram saknar delningslänk för webben: på mobil öppnas delningsmenyn med bilden,
  // annars kopieras texten och bilden laddas ned för att läggas upp i appen.
  share.querySelector('.js-instagram').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(text); } catch {}
    if (image) {
      try {
        const blob = await (await fetch(image)).blob();
        const file = new File([blob], 'dagbok.jpg', { type: blob.type });
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
          await navigator.share({ files: [file], text: title });
          return say('Texten är kopierad – klistra in den som bildtext i Instagram.');
        }
        const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: 'dagbok.jpg' });
        a.click();
      } catch {}
    }
    say(image
      ? 'Bilden är nedladdad och texten kopierad. Skapa ett inlägg i Instagram, välj bilden och klistra in texten.'
      : 'Texten är kopierad. Instagram kräver en bild – lägg till en bild på inlägget för bästa resultat.');
  });
}
