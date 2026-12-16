(() => {
  const S = window.SITE, $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const money = v => (Math.round(v * 100) / 100).toLocaleString('en-US', {maximumFractionDigits: 2});

  let cart = [];
  try { cart = JSON.parse(localStorage.getItem('cart') || '[]'); } catch (e) {}
  const save = () => { try { localStorage.setItem('cart', JSON.stringify(cart)); } catch (e) {} render(); };
  const count = () => cart.reduce((a, l) => a + l.qty, 0);
  const total = () => cart.reduce((a, l) => a + l.qty * l.price, 0);

  // addons: [{id, name, price}] picked in the sheet (rice type, serving, extras)
  function add(item, option, addons = []) {
    const ids = addons.map(a => a.id).sort((a, b) => a - b);
    const key = item.id + ':' + (option ? option.id : '') + ':' + ids.join(',');
    const ex = cart.find(l => l.key === key);
    if (ex) ex.qty++;
    else cart.push({key, item_id: item.id, option_id: option ? option.id : null, addon_ids: ids, name: item.name,
      option: option ? option.name : null, details: describe(addons),
      price: (option ? option.price : item.price) + addons.reduce((t, a) => t + a.price, 0), image: item.image, lead: item.lead || 0, cat: item.cat || null, free: !!item.free, branches: item.branches || [], qty: 1});
    save(); toast(S.t.added);
  }

  // ["chutney","chutney","yogurt"] -> "chutney ×2، yogurt"
  function describe(addons) {
    const seen = new Map();
    addons.forEach(a => seen.set(a.id, {name: a.name, n: (seen.get(a.id)?.n || 0) + 1}));
    return [...seen.values()].map(v => v.name + (v.n > 1 ? ' ×' + v.n : '')).join('، ');
  }

  function toast(msg) {
    const t = $('[data-toast]'); if (!t) return;
    t.textContent = msg; t.classList.add('show'); clearTimeout(t._h); t._h = setTimeout(() => t.classList.remove('show'), 1400);
  }

  // the branch the customer picked; dishes only one branch makes are hidden for the other
  let branch = null;
  try { branch = parseInt(localStorage.getItem('branch')) || null; } catch (e) {}
  const okAt = (list, b) => !b || !list || !list.length || list.map(Number).includes(Number(b));
  function setBranch(b) {
    branch = b ? Number(b) : null;
    try { localStorage.setItem('branch', branch || ''); } catch (e) {}
    $$('[data-branch-btn]').forEach(x => x.classList.toggle('on', Number(x.dataset.branchBtn) === branch));
    $$('[data-dish][data-branches]').forEach(d => d.hidden = !okAt(d.dataset.branches.split(','), branch));
  }
  document.addEventListener('click', e => { const x = e.target.closest('[data-branch-btn]'); if (x) setBranch(Number(x.dataset.branchBtn) === branch ? null : x.dataset.branchBtn); });
  setBranch(branch);

  // checkout: delivery fee of the chosen area (far areas cost more), else the branch fee.
  // Free when a dish in the cart is marked free delivery, or the cart has enough meals.
  function deliveryFee() {
    const row = $('[data-delivery]');
    if (!row) return {};
    const D = JSON.parse(row.dataset.delivery);
    const ful = $('input[name=fulfillment]:checked'), cb = $('input[name=branch_id]:checked'), ar = $('select[name=area_id]');
    const b = D.branches.find(x => cb && x.id === Number(cb.value)) || {fee: 0, areas: []};
    const a = ar && b.areas.find(x => x.id === Number(ar.value));
    const meals = cart.filter(l => !D.sides.includes(Number(l.cat))).reduce((n, l) => n + l.qty, 0);
    const why = cart.some(l => l.free) ? 'dish' : (D.free_meals > 0 && meals >= D.free_meals ? 'meals' : null);
    const base = a ? a.fee : b.fee;
    const dl = ful && ful.value === 'delivery';
    const r = {fee: !dl || why ? 0 : base, why, base, meals};
    const val = $('[data-delivery-val]');
    if (val) {
      val.textContent = r.fee > 0 ? `${money(r.fee)} ${S.aed}` : row.dataset.free;
      row.hidden = !dl;
    }
    const hint = $('[data-free-hint]');
    if (hint) {
      const left = D.free_meals - meals;
      const show = dl && !why && base > 0 && D.free_meals > 0 && left > 0 && cart.length > 0;
      hint.hidden = !show;
      if (show) hint.textContent = row.dataset.hint.replace(':n', left);
    }
    return r;
  }

  function render() {
    $$('[data-cart-count]').forEach(e => e.textContent = count());
    $$('[data-cart-total]').forEach(e => e.textContent = money(total()));
    // checkout: the cash fee counts only while cash is the chosen payment
    const feeRow = $('[data-cash-fee]'), pmc = $('input[name=payment_method]:checked');
    const fee = feeRow && pmc && pmc.value === 'cash' ? Number(feeRow.dataset.cashFee) || 0 : 0;
    if (feeRow) feeRow.hidden = fee <= 0;
    const del = deliveryFee();
    $$('[data-grand-total]').forEach(e => e.textContent = money(total() + fee + (del.fee || 0)));
    $$('.cartbar').forEach(e => e.classList.toggle('show', count() > 0 && !document.querySelector('[data-checkout]')));
    $$('[data-cart-foot]').forEach(e => e.hidden = !cart.length);
    $$('[data-cart-lines]').forEach(box => {
      if (!cart.length) {
        box.innerHTML = `<div class="empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg><b>${esc(S.t.empty)}</b><div>${esc(S.t.emptySub)}</div></div>`;
        return;
      }
      const cb = $('input[name=branch_id]:checked');
      const at = cb ? Number(cb.value) : null;
      box.innerHTML = cart.map((l, i) => `
        <div class="line${okAt(l.branches, at) ? '' : ' na'}">
          ${l.image ? `<img src="${esc(l.image)}" alt="">` : ''}
          <div class="nm"><b>${esc(l.name)}</b>${l.option ? `<small>${esc(l.option)}</small><br>` : ''}${l.details ? `<small class="det">${esc(l.details)}</small>` : ''}<small>${money(l.price)} ${esc(S.aed)}</small>${okAt(l.branches, at) ? '' : `<small class="na-l">${esc(S.t.notHere)}</small>`}</div>
          <div class="qty"><button type="button" data-dec="${i}" aria-label="-">−</button><span>${l.qty}</span><button type="button" data-inc="${i}" aria-label="+">+</button></div>
        </div>`).join('');
    });
    // the owner's rule: banquets, cooking service or many lamb/fish meals are paid by card only
    const oo = $('[data-online-only]');
    let blocked = false;
    if (oo) {
      const R = JSON.parse(oo.dataset.onlineOnly);
      const meals = cart.filter(l => R.counted.includes(l.cat)).reduce((n, l) => n + l.qty, 0);
      const need = R.on && (cart.some(l => R.always.includes(l.cat)) || meals > R.max_meals);
      const card = $('input[name=payment_method][value=card]');
      $$('input[name=payment_method]').forEach(r => { if (r.value !== 'card') { r.disabled = need; r.closest('label').classList.toggle('disabled', need); if (need && r.checked) r.checked = false; } });
      if (need && card) card.checked = true;
      blocked = need && !card;
      oo.hidden = !need;
      oo.textContent = need ? (card ? oo.dataset.msg : oo.dataset.noCard) : '';
      oo.classList.toggle('err', blocked);
    }
    const sub = $('[data-submit]');
    if (sub) { const pm = $('input[name=payment_method]:checked'); sub.textContent = pm ? sub.dataset[pm.value === 'whatsapp' ? 'wa' : pm.value] : (blocked ? sub.dataset.card : sub.dataset.wa); const cbx = $('input[name=branch_id]:checked'), bad = cbx ? cart.filter(l => !okAt(l.branches, cbx.value)) : [];
      sub.disabled = !cart.length || !pm || blocked || sub.hasAttribute('data-paused') || bad.length > 0;
      const be = $('[data-branch-err]');
      if (be) { const bn = cbx ? (S.branches.find(b => b.id === Number(cbx.value)) || {}).name : ''; be.hidden = !bad.length; be.textContent = bad.map(l => S.t.notAtBranch.replace(':item', l.name).replace(':branch', bn)).join(' · '); } }
  }

  // drawer + option sheet
  const scrim = $('[data-scrim]'), drawer = $('[data-drawer]'), sheet = $('[data-sheet]'), mnav = $('[data-mnav]');
  const open = el => { el.classList.add('open'); scrim.classList.add('open'); document.body.style.overflow = 'hidden'; };
  const closeAll = () => { [drawer, sheet, scrim, mnav].forEach(e => e && e.classList.remove('open')); document.body.style.overflow = ''; };
  scrim && scrim.addEventListener('click', closeAll);
  document.addEventListener('keydown', e => e.key === 'Escape' && closeAll());

  const plus = v => v > 0 ? `+${money(v)} <small>${esc(S.aed)}</small>` : '';
  const head = (title, required, hint = '') => `<div class="grp-h"><span><b>${esc(title)}</b>${hint ? `<small>${esc(hint)}</small>` : ''}</span><span class="${required ? 'req' : 'opt-l'}">${esc(required ? S.t.required : S.t.optional)}</span></div>`;
  // a paid extra in a multi-choice group is counted (2 chutney); free choices like rice are ticked
  // and a counter group (number of plates) counts every choice, up to the group max
  const counted = (g, a) => g.max > 0 || (g.multiple && a.price > 0);
  // a plates counter with pictures (1 to 5 plates) is shown as picture choices
  const pictured = g => g.max > 0 && g.addons.length === 1 && (g.imgs || []).length === g.max;
  const platesName = n => n === 1 ? S.t.plates[0] : n === 2 ? S.t.plates[1] : S.t.plates[2].replace(':n', n);
  const startAt = (g, ai) => g.max > 0 && g.required && ai === 0 ? 1 : 0;

  function openOptions(item) {
    const groups = item.groups || [];
    sheet.innerHTML = `
      <div class="ph${item.image && /\/(photos|menu)\//.test(item.image) ? ' menu' : ''}">${item.image ? `<img src="${esc(item.image)}" alt="">` : ''}<button class="x" data-close>&times;</button></div>
      <div class="in">
        <h3 style="font-size:1.4rem">${esc(item.name)}</h3>
        ${item.desc ? `<p style="color:var(--muted);margin:4px 0 6px">${esc(item.desc)}</p>` : ''}
        ${item.options.length ? `<div class="grp">${head(S.t.chooseOne, true)}
          ${item.options.map((o, i) => `<label class="opt"><span class="l"><input type="radio" name="opt" value="${i}" ${i === 0 ? 'checked' : ''}>${esc(o.name)}</span><span class="price">${money(o.price)} <small>${esc(S.aed)}</small></span></label>`).join('')}</div>` : ''}
        ${groups.map((g, gi) => `<div class="grp" data-g="${gi}">${head(g.name, g.required, g.multiple ? S.t.chooseMany : '')}
          ${pictured(g) ? `<div class="plates">${g.imgs.map((src, i) => `<label class="plate" data-n="${i + 1}"><input type="radio" name="p${gi}" value="${i + 1}" ${i === 0 ? 'checked' : ''}><img src="${esc(src)}" alt="" loading="lazy"><span>${esc(platesName(i + 1))}</span></label>`).join('')}</div>`
          : g.addons.map((a, ai) => counted(g, a)
            ? `<div class="opt cnt${startAt(g, ai) ? ' on' : ''}" data-a="${gi}:${ai}" data-count="${startAt(g, ai)}"><span class="l">${esc(a.name)}${g.max > 0 ? ` <small style="color:var(--muted)">(1 - ${g.max})</small>` : ''} <span class="price">${plus(a.price)}</span></span><span class="qty"><button type="button" data-am aria-label="-">−</button><span data-n>${startAt(g, ai)}</span><button type="button" data-ap aria-label="+">+</button></span></div>`
            : `<label class="opt"><span class="l"><input type="${g.multiple ? 'checkbox' : 'radio'}" name="g${gi}" value="${ai}">${esc(a.name)}</span><span class="price">${plus(a.price)}</span></label>`).join('')}</div>`).join('')}
        <button class="btn btn-primary btn-block" data-confirm style="margin-top:8px"></button>
      </div>`;
    open(sheet);

    const btn = $('[data-confirm]', sheet);
    const picked = () => {
      const oi = $('input[name=opt]:checked', sheet);
      const option = item.options.length ? item.options[+(oi ? oi.value : 0)] : null;
      const addons = [];
      let missing = null;
      groups.forEach((g, gi) => {
        const sel = $$(`input[name=g${gi}]:checked`, sheet).map(x => g.addons[+x.value]);
        const pn = $(`input[name=p${gi}]:checked`, sheet);
        if (pn) for (let n = +pn.value; n > 0; n--) sel.push(g.addons[0]);
        $$(`[data-a^="${gi}:"]`, sheet).forEach(r => {
          for (let n = +r.dataset.count || 0; n > 0; n--) sel.push(g.addons[+r.dataset.a.split(':')[1]]);
        });
        if (g.required && !sel.length && missing === null) missing = gi;
        addons.push(...sel);
      });
      return {option, addons, missing};
    };
    // a lamb cut caps the plates: hide the counts above it and step down to the most allowed
    const capPlates = () => {
      const cap = Math.min(99, ...picked().addons.filter(a => a.cap).map(a => a.cap));
      groups.forEach((g, gi) => {
        if (!pictured(g)) return;
        const boxes = $$('.plate', $(`.grp[data-g="${gi}"]`, sheet));
        boxes.forEach(l => { l.hidden = +l.dataset.n > cap; });
        const on = $(`input[name=p${gi}]:checked`, sheet);
        if (on && +on.value > cap) $('input', boxes[Math.min(cap, boxes.length) - 1]).checked = true;
      });
    };
    const refresh = () => {
      capPlates();
      const {option, addons, missing} = picked();
      const total = (option ? option.price : item.price) + addons.reduce((t, a) => t + a.price, 0);
      btn.innerHTML = `+ ${esc(S.t.add)} · ${money(total)} <small>${esc(S.aed)}</small>`;
      btn.classList.toggle('muted', missing !== null);
    };
    // an optional single-choice group can be cleared by tapping the chosen one again
    $$('.grp[data-g] input[type=radio]', sheet).forEach(r => r.addEventListener('click', () => {
      const g = groups[+r.closest('.grp').dataset.g];
      if (!g.required && r.dataset.was === '1') r.checked = false;
      $$(`input[name="${r.name}"]`, sheet).forEach(x => { x.dataset.was = x.checked ? '1' : ''; });
      refresh();
    }));
    sheet.onchange = refresh;
    sheet.onclick = e => {
      const b = e.target.closest('[data-am],[data-ap]'); if (!b) return;
      const r = b.closest('[data-a]');
      const gi = r.dataset.a.split(':')[0], g = groups[+gi];
      const others = g.max > 0 ? $$(`[data-a^="${gi}:"]`, sheet).filter(x => x !== r).reduce((t, x) => t + (+x.dataset.count || 0), 0) : 0;
      const floor = g.max > 0 && g.required && others === 0 ? 1 : 0;
      const top = g.max > 0 ? g.max - others : 10;
      const n = Math.max(floor, Math.min(top, (+r.dataset.count || 0) + (b.matches('[data-ap]') ? 1 : -1)));
      r.dataset.count = n; $('[data-n]', r).textContent = n; r.classList.toggle('on', n > 0);
      refresh();
    };
    refresh();

    btn.onclick = () => {
      const {option, addons, missing} = picked();
      if (missing !== null) {
        const box = $(`.grp[data-g="${missing}"]`, sheet);
        box.classList.remove('need'); void box.offsetWidth; box.classList.add('need');
        box.scrollIntoView({block: 'center', behavior: 'smooth'});
        return;
      }
      add(item, option, addons); closeAll();
    };
  }

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-add],[data-open-cart],[data-open-nav],[data-close],[data-inc],[data-dec]');
    if (!t) return;
    if (t.matches('[data-open-nav]')) open(mnav);
    else if (t.matches('[data-open-cart]')) { e.preventDefault(); if (mnav) mnav.classList.remove('open'); render(); open(drawer); }
    else if (t.matches('[data-close]')) closeAll();
    else if (t.matches('[data-inc]')) { cart[+t.dataset.inc].qty++; save(); }
    else if (t.matches('[data-dec]')) { const l = cart[+t.dataset.dec]; if (--l.qty <= 0) cart.splice(+t.dataset.dec, 1); save(); }
    else if (t.matches('[data-add]')) {
      const item = (window.ITEMS || {})[t.dataset.add]; if (!item) return;
      if ((item.options && item.options.length) || (item.groups && item.groups.length)) openOptions(item);
      else { add(item, null); t.classList.add('done'); setTimeout(() => t.classList.remove('done'), 700); }
    }
  });

  // checkout
  const form = $('[data-checkout]');
  if (form) {
    const addr = $('[data-address]', form);
    // start on the branch picked on the menu, and remember a new choice
    const pre = branch && $(`input[name=branch_id][value="${branch}"]`, form);
    if (pre) pre.checked = true;
    // delivery area: the list follows the chosen branch, and each far area shows its fee
    const areaSel = $('select[name=area_id]', form);
    const areaField = areaSel && areaSel.closest('.field');
    let areaCount = 0;
    const showArea = () => { if (areaField) areaField.hidden = !areaCount || $('input[name=fulfillment]:checked', form).value !== 'delivery'; };
    const fillAreas = () => {
      if (!areaSel) return;
      const D = JSON.parse($('[data-delivery]').dataset.delivery), cb = $('input[name=branch_id]:checked', form);
      const b = D.branches.find(x => cb && x.id === Number(cb.value)) || {areas: [], fee: 0};
      const keep = areaSel.value;
      areaSel.innerHTML = `<option value="">${esc(areaSel.dataset.ph)}</option>` + b.areas.map(a => `<option value="${a.id}">${esc(a.name)}${a.fee > 0 ? ` (+${money(a.fee)} ${esc(S.aed)})` : ''}</option>`).join('');
      let saved = null;
      try { saved = localStorage.getItem('area'); } catch (e) {}
      if (b.areas.some(a => String(a.id) === keep)) areaSel.value = keep;
      else if (saved && b.areas.some(a => String(a.id) === saved)) areaSel.value = saved;
      areaCount = b.areas.length;
      // the branch stopped meal delivery: only pickup, unless the cart holds only banquets / cooking service
      const del = $('input[name=fulfillment][value=delivery]', form), offNote = $('[data-delivery-off]', form);
      const off = !!b.off && cart.some(l => !(D.big || []).includes(l.cat));
      if (del) {
        del.disabled = off;
        del.closest('label').classList.toggle('disabled', off);
        if (off && del.checked) { $('input[name=fulfillment][value=pickup]', form).checked = true; addr.hidden = true; }
      }
      if (offNote) offNote.hidden = !off;
      showArea();
    };
    fillAreas();
    form.addEventListener('change', e => {
      if (e.target.name === 'branch_id') { setBranch(e.target.value); fillAreas(); }
      if (e.target.name === 'area_id') { try { localStorage.setItem('area', e.target.value); } catch (x) {} }
    });
    // when: as soon as possible, or a set time from the choices. Ordinary dishes are for today;
    // banquets and the cooking service need hours of notice and can be booked on a later day.
    const H = S.hours, whenAt = $('[data-when-at]', form), note = $('[data-lead-note]', form);
    const daySel = $('[data-day]', form), timeSel = $('[data-time]', form), at = $('input[name=scheduled_at]', form);
    const asap = $('input[name=when][value=now]', form), later = $('input[name=when][value=later]', form);
    const loc = (S.locale === 'ar' ? 'ar' : 'en') + '-u-nu-latn';
    // Abu Dhabi wall clock (UTC+4, no daylight saving) kept in a Date's UTC fields, whatever the phone's zone
    const abuDhabi = ms => new Date(ms + 4 * 3600e3);
    const hm = t => t.split(':').map(Number);
    const two = n => String(n).padStart(2, '0');
    const key = d => `${d.getUTCFullYear()}-${two(d.getUTCMonth() + 1)}-${two(d.getUTCDate())}`;
    const fmt = (d, o) => d.toLocaleString(loc, {timeZone: 'UTC', ...o});
    let days = [];
    const build = lead => {
      const now = abuDhabi(Date.now()), earliest = abuDhabi(Date.now() + (lead ? lead * 60 : H.meal) * 60e3 - 5 * 60e3);
      const [oh, om] = hm(H.open), [lh, lm] = hm(H.last);
      days = [];
      for (let i = 0; i <= (lead > 0 ? H.days : 0); i++) {
        const d = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate() + i));
        const slots = [];
        for (let m = oh * 60 + om; m <= lh * 60 + lm; m += H.step) {
          const t = new Date(d.getTime() + m * 60e3);
          if (t >= earliest && t >= now) slots.push(t);
        }
        if (slots.length) days.push({i, d, slots});
      }
      const open = now.getUTCHours() * 60 + now.getUTCMinutes();
      return open >= oh * 60 + om && open <= lh * 60 + lm;
    };
    const fillTimes = () => {
      const day = days[+daySel.value] || days[0];
      const keep = timeSel.value;
      timeSel.innerHTML = day ? day.slots.map(t => `<option value="${key(t)}T${two(t.getUTCHours())}:${two(t.getUTCMinutes())}">${fmt(t, {hour: 'numeric', minute: '2-digit'})}</option>`).join('') : '';
      if ([...timeSel.options].some(o => o.value === keep)) timeSel.value = keep;
      at.value = later.checked ? timeSel.value : '';
    };
    const syncWhen = () => {
      const lead = Math.max(0, ...cart.map(l => l.lead || 0));
      const openNow = build(lead);
      const prevDay = daySel.value;
      daySel.innerHTML = days.map((x, n) => `<option value="${n}">${x.i === 0 ? S.t.today : x.i === 1 ? S.t.tomorrow : fmt(x.d, {weekday: 'long', day: 'numeric', month: 'numeric'})}</option>`).join('');
      if (prevDay && days[+prevDay]) daySel.value = prevDay;
      $('[data-day-f]', form).hidden = lead === 0;
      const noAsap = lead > 0 || !openNow;
      asap.disabled = noAsap;
      $('[data-asap]', form).classList.toggle('disabled', noAsap);
      if (noAsap && asap.checked) later.checked = true;
      note.hidden = !lead && days.length > 0;
      note.textContent = !days.length ? S.t.closedToday : (lead ? S.t.leadNote.replaceAll(':hours', lead) : '');
      whenAt.hidden = !later.checked || !days.length;
      fillTimes();
    };
    syncWhen();
    daySel.addEventListener('change', e => { e.stopPropagation(); fillTimes(); });
    timeSel.addEventListener('change', e => { e.stopPropagation(); at.value = timeSel.value; });
    form.addEventListener('change', () => { addr.hidden = $('input[name=fulfillment]:checked', form).value !== 'delivery'; showArea(); syncWhen(); render(); });
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const err = $('[data-err]', form), btn = $('[data-submit]', form);
      err.hidden = true;
      const body = Object.fromEntries(new FormData(form).entries());
      if (body.when !== 'later') delete body.scheduled_at;
      if (body.fulfillment !== 'delivery' || !body.area_id) delete body.area_id;
      if (body.fulfillment === 'delivery' && areaCount && !body.area_id) { err.textContent = areaSel.dataset.req; err.hidden = false; areaSel.focus(); return; }
      delete body.when;
      body.items = cart.map(l => ({item_id: l.item_id, option_id: l.option_id, addon_ids: l.addon_ids || [], quantity: l.qty}));
      const label = btn.textContent; btn.disabled = true; btn.textContent = S.t.sending;
      try {
        const res = await fetch(form.dataset.action, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)});
        const data = await res.json();
        if (!res.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' · ') : (data.message || 'Error'));
        if (body.payment_method === 'whatsapp') {
          cart = []; save();
          // go to the order page; it opens WhatsApp with the order text
          location.href = data.status_url + '?wa=1';
        } else if (body.payment_method === 'cash') {
          cart = []; save();
          location.href = data.status_url;
        } else {
          location.href = data.redirect;
        }
      } catch (ex) {
        err.textContent = ex.message; err.hidden = false; btn.disabled = false; btn.textContent = label;
      }
    });
  }

  render();
})();
