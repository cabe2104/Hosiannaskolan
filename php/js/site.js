const T = window.I18N || {};

// Meny på mobil
const toggle = document.querySelector('.nav-toggle');
if (toggle) toggle.addEventListener('click', () => {
  const open = document.getElementById('nav').classList.toggle('open');
  toggle.setAttribute('aria-expanded', open);
});

// Före/efter-reglage
document.querySelectorAll('.compare input[type=range]').forEach((r) => {
  r.addEventListener('input', () => r.closest('.compare').style.setProperty('--pos', r.value + '%'));
});

// Bildspel (brandbilder och annonser): byter bild automatiskt, pausar vid hovring/fokus och
// startar inte av sig själv om besökaren valt minskade animationer.
document.querySelectorAll('[data-carousel]').forEach((show) => {
  const slides = [...show.querySelectorAll('.slide')];
  const dots = [...show.querySelectorAll('.slide-dots button')];
  const pauseBtn = show.querySelector('.slide-pause');
  const caps = [...show.querySelectorAll('.carousel-caption')];
  if (slides.length < 2) { slides[0]?.classList.add('on'); return; }
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let i = 0, timer = null, paused = reduced, hover = false;
  const go = (n) => {
    slides[i].classList.remove('on'); caps[i]?.classList.remove('on'); dots[i]?.removeAttribute('aria-current');
    i = (n + slides.length) % slides.length;
    slides[i].classList.add('on'); caps[i]?.classList.add('on'); dots[i]?.setAttribute('aria-current', 'true');
  };
  const ms = (Number(show.dataset.interval) || 5) * 1000;
  const schedule = () => { clearInterval(timer); if (!paused && !hover) timer = setInterval(() => go(i + 1), ms); };
  const setPaused = (p) => {
    paused = p;
    pauseBtn.textContent = p ? '►' : '❚❚';
    pauseBtn.setAttribute('aria-label', p ? T.play : T.pause);
    schedule();
  };
  slides.forEach((s, n) => s.setAttribute('aria-roledescription', 'slide') || s.setAttribute('aria-label', `${n + 1} / ${slides.length}`));
  show.querySelector('.slide-prev').onclick = () => { go(i - 1); schedule(); };
  show.querySelector('.slide-next').onclick = () => { go(i + 1); schedule(); };
  dots.forEach((d, n) => (d.onclick = () => { go(n); schedule(); }));
  pauseBtn.onclick = () => setPaused(!paused);
  const frame = show.querySelector('.carousel-frame');
  frame.addEventListener('mouseenter', () => { hover = true; schedule(); });
  frame.addEventListener('mouseleave', () => { hover = false; schedule(); });
  frame.addEventListener('focusin', () => { hover = true; schedule(); });
  frame.addEventListener('focusout', () => { hover = false; schedule(); });
  // Svep på mobil
  let x0 = null;
  frame.addEventListener('touchstart', (e) => (x0 = e.touches[0].clientX), { passive: true });
  frame.addEventListener('touchend', (e) => {
    if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 40) { go(i + (dx < 0 ? 1 : -1)); schedule(); }
  });
  slides[0].classList.add('on');
  setPaused(paused);
});

// Beställningsformulär: frånpris och eget belopp, länkfält för stora paketet,
// Swishnummer per organisation, fakturafält
const form = document.querySelector('.order-form');
if (form) {
  const sum = form.querySelector('.sum-price');
  const inv = form.querySelector('.invoice-fields');
  const swishTo = form.querySelector('.swish-to');
  const swishRadio = form.querySelector('input[name=payment][value=swish]');
  const amount = form.querySelector('input[name=amount]');
  const amountErr = form.querySelector('.amount-error');
  const amountHelp = form.querySelector('.amount-help');
  const bigOnly = form.querySelector('.big-only');
  const update = () => {
    const p = form.querySelector('input[name=packageId]:checked');
    const min = p ? Number(p.dataset.price) : 0;
    // Beloppsfältet är tomt från början. Beloppet måste vara minst det valda paketets frånpris.
    amount.min = Math.max(1, min);
    if (p && min) amountHelp.textContent = amountHelp.dataset.tpl.replace('{p}', Number(min).toLocaleString(sum.dataset.locale) + sum.dataset.cur);
    const own = amount.value === '' ? null : Number(amount.value);
    const tooLow = own !== null && own < min;
    amount.setCustomValidity(tooLow ? p.dataset.minText : '');
    amountErr.textContent = tooLow ? p.dataset.minText : '';
    amountErr.hidden = !tooLow;
    // Tomt belopp = paketets pris. Ett högre belopp går också bra, men inte ett lägre.
    const total = own !== null ? own : min;
    sum.textContent = p && total >= Math.max(1, min) ? Number(total).toLocaleString(sum.dataset.locale) + sum.dataset.cur : '–';
    if (bigOnly) bigOnly.hidden = !p || p.dataset.tier !== 'stor';
    const bas = !!p && p.dataset.tier === 'bas';
    form.querySelectorAll('.logo-field').forEach((el) => (el.hidden = bas));
    form.querySelectorAll('.bas-only').forEach((el) => (el.hidden = !bas));
    const swish = form.querySelector('input[name=org]:checked')?.dataset.swish || '';
    swishTo.textContent = swish ? `${swishTo.dataset.to} ${swish}` : swishTo.dataset.missing;
    swishRadio.disabled = !swish;
    if (!swish && swishRadio.checked) form.querySelector('input[name=payment][value=faktura]').checked = true;
    const faktura = form.querySelector('input[name=payment]:checked')?.value === 'faktura';
    inv.hidden = !faktura;
    inv.querySelectorAll('input[name=invoiceEmail], textarea').forEach((el) => (el.required = faktura));
  };
  form.addEventListener('change', update);
  amount.addEventListener('input', update);
  // När beställningen skickas: spärra knappen och visa en spinner, så att ingen råkar beställa två gånger.
  const submitBtn = form.querySelector('.order-submit');
  form.addEventListener('submit', (e) => {
    if (form.dataset.sending) { e.preventDefault(); return; }
    form.dataset.sending = '1';
    submitBtn.disabled = true;
    submitBtn.setAttribute('aria-busy', 'true');
    submitBtn.innerHTML = '<span class="spinner" aria-hidden="true"></span>' + submitBtn.dataset.busy;
  });
  // Går man tillbaka till sidan med webbläsarens bakåtknapp ska knappen fungera igen.
  const label = submitBtn.innerHTML;
  window.addEventListener('pageshow', () => { delete form.dataset.sending; submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); submitBtn.innerHTML = label; });
  // Dolda fält (sidan för flergångsstödjare) visas om något i dem måste fyllas i.
  form.addEventListener('invalid', (e) => { const d = e.target.closest('details'); if (d) d.open = true; }, true);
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
    await navigator.clipboard.writeText(url); say(T.link_copied);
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
          return say(T.ig_copied_share);
        }
        const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: 'dagbok.jpg' });
        a.click();
      } catch {}
    }
    say(image ? T.ig_downloaded : T.ig_noimage);
  });
}

// Gåva: namnet måste fyllas i om givaren vill synas på sidan Sponsorer.
document.querySelectorAll('.gift-form').forEach((form) => {
  const show = form.querySelector('input[name=visa]');
  const name = form.querySelector('input[name=namn]');
  const other = form.querySelector('input[name=annat]');
  const update = () => {
    if (show && name) name.required = show.checked;
    if (other) other.required = !!form.querySelector('.amount-other input:checked');
  };
  form.addEventListener('change', update);
  update();
});

// Fler bilder i ett dagboksinlägg: klick öppnar bilden stort, pilar/svep byter bild.
document.querySelectorAll('[data-lightbox]').forEach((grid) => {
  const links = [...grid.querySelectorAll('a')];
  const dlg = grid.nextElementSibling;
  if (!dlg || !dlg.showModal) return;
  const img = dlg.querySelector('img'), count = dlg.querySelector('.lb-count');
  let i = 0;
  const show = (n) => {
    i = (n + links.length) % links.length;
    img.src = links[i].getAttribute('href');
    img.alt = links[i].querySelector('img').alt;
    if (count) count.textContent = (i + 1) + ' / ' + links.length;
  };
  links.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); show(n); dlg.showModal(); }));
  dlg.querySelector('.lb-close').addEventListener('click', () => dlg.close());
  dlg.querySelector('.lb-prev')?.addEventListener('click', () => show(i - 1));
  dlg.querySelector('.lb-next')?.addEventListener('click', () => show(i + 1));
  dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
  dlg.addEventListener('keydown', (e) => {
    if (links.length < 2) return;
    if (e.key === 'ArrowLeft') show(i - 1);
    if (e.key === 'ArrowRight') show(i + 1);
  });
  let x0 = null;
  dlg.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
  dlg.addEventListener('touchend', (e) => {
    if (x0 === null || links.length < 2) return;
    const dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 40) show(dx < 0 ? i + 1 : i - 1);
  });
});
