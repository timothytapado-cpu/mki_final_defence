// Small progressive enhancements. Every page also works without JavaScript.
document.addEventListener('click', (e) => {
  const open = e.target.closest('[data-open]');
  if (open) {
    const dlg = document.getElementById(open.dataset.open);
    if (dlg && dlg.showModal) dlg.showModal();
    return;
  }
  const close = e.target.closest('[data-close]');
  if (close) {
    close.closest('dialog')?.close();
    return;
  }
  if (e.target.closest('[data-sidebar-open]')) { document.body.classList.add('sidebar-open'); return; }
  if (e.target.closest('[data-sidebar-close]')) { document.body.classList.remove('sidebar-open'); return; }

  // Clickable table rows
  const row = e.target.closest('tr[data-href]');
  if (row && !e.target.closest('a, button, input, select, form, label')) {
    window.location.href = row.dataset.href;
    return;
  }

  // Close open dropdown menus when clicking elsewhere
  document.querySelectorAll('details.menu[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});

// Confirmation dialog for every action that changes data (the server puts data-confirm on the button or form).
function askConfirm(message, label, tone) {
  return new Promise((resolve) => {
    let dlg = document.getElementById('confirm-dialog');
    if (!dlg) {
      dlg = document.createElement('dialog');
      dlg.id = 'confirm-dialog';
      dlg.className = 'modal confirm-modal';
      dlg.setAttribute('aria-labelledby', 'confirm-title');
      dlg.innerHTML = '<div class="modal-head"><h3 id="confirm-title">Please confirm</h3></div>'
        + '<div class="modal-body"><div class="confirm-row"><span class="confirm-icon" aria-hidden="true">!</span><p class="confirm-text"></p></div></div>'
        + '<div class="modal-foot"><button type="button" class="btn btn-default" data-answer="no">Go back</button><button type="button" class="btn" data-answer="yes"></button></div>';
      document.body.appendChild(dlg);
    }
    const yes = dlg.querySelector('[data-answer=yes]');
    const no = dlg.querySelector('[data-answer=no]');
    dlg.querySelector('.confirm-text').textContent = message;
    dlg.querySelector('#confirm-title').textContent = label ? label + '?' : 'Please confirm';
    yes.textContent = label ? 'Yes, ' + label.charAt(0).toLowerCase() + label.slice(1) : 'Yes, continue';
    yes.className = 'btn btn-' + (tone || 'primary');
    dlg.classList.toggle('confirm-danger', tone === 'danger');
    const done = (answer) => { dlg.close(); yes.onclick = no.onclick = dlg.oncancel = null; resolve(answer); };
    yes.onclick = () => done(true);
    no.onclick = () => done(false);
    dlg.oncancel = (ev) => { ev.preventDefault(); done(false); };
    dlg.showModal();
    (tone === 'danger' ? no : yes).focus();
  });
}

document.addEventListener('submit', (e) => {
  const form = e.target;
  if (form.dataset.confirmed) { delete form.dataset.confirmed; return; }
  const btn = e.submitter && e.submitter.form === form ? e.submitter : null;
  let msg = (btn && btn.dataset.confirm) || form.dataset.confirm;
  let label = (btn && btn.dataset.confirmLabel) || form.dataset.confirmLabel || '';
  // Unticking "Active" on a product record asks a stronger question.
  const un = form.dataset.confirmUncheck && form.querySelector(`[name="${form.dataset.confirmUncheck}"]`);
  let tone = null;
  if (un && un.defaultChecked && !un.checked) { msg = form.dataset.confirmUncheckMessage; label = 'Hide product'; tone = 'danger'; }
  if (!msg) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  const cls = (btn || form.querySelector('[type=submit]') || {}).className || '';
  tone = tone || (/btn-(danger|ghost-danger)/.test(cls) ? 'danger' : /btn-success/.test(cls) ? 'success' : /btn-warning/.test(cls) ? 'warning' : 'primary');
  askConfirm(msg, label, tone).then((ok) => {
    if (!ok) return;
    form.dataset.confirmed = '1';
    if (form.requestSubmit) form.requestSubmit(btn || undefined); else form.submit();
  });
}, true);

// Money and quantity boxes: thousands commas as you type, 2 decimals for money when you leave the box.
function groupDigits(raw, decimals) {
  let v = raw.replace(/[^0-9.]/g, '');
  const dot = v.indexOf('.');
  let int = dot >= 0 ? v.slice(0, dot) : v;
  let frac = dot >= 0 ? v.slice(dot + 1).replace(/\./g, '').slice(0, decimals) : null;
  int = int.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return frac === null || decimals === 0 ? int : int + '.' + frac;
}
document.addEventListener('input', (e) => {
  const el = e.target;
  if (!el.matches || !el.matches('[data-money],[data-number]')) return;
  const before = el.value.slice(0, el.selectionStart).replace(/[^0-9.]/g, '').length;
  el.value = groupDigits(el.value, el.hasAttribute('data-money') ? 2 : 3);
  let pos = 0, seen = 0;
  while (pos < el.value.length && seen < before) { if (/[0-9.]/.test(el.value[pos])) seen++; pos++; }
  el.setSelectionRange(pos, pos);
});
document.addEventListener('focusout', (e) => {
  const el = e.target;
  if (!el.matches || !el.matches('[data-money]') || el.value === '') return;
  const n = parseFloat(el.value.replace(/,/g, ''));
  if (!isNaN(n)) el.value = n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
});

// Show the reference field only for e-wallet / bank transfer at checkout
function syncPaymentFields() {
  const checked = document.querySelector('input[name=method_code]:checked');
  const prepaid = document.querySelector('[data-prepaid-fields]');
  if (!prepaid) return;
  const isPrepaid = checked && checked.dataset.prepaid === '1';
  prepaid.hidden = !isPrepaid;
  prepaid.querySelectorAll('[data-required-if-prepaid]').forEach((i) => { i.required = !!isPrepaid; });
  const hint = document.querySelector('[data-pay-hint]');
  if (hint && checked) hint.textContent = checked.dataset.hint || '';
  // Show the QR code of the chosen e-payment method only.
  prepaid.querySelectorAll('[data-qr-method]').forEach((box) => { box.hidden = !checked || box.dataset.qrMethod !== checked.value; });
}
document.addEventListener('change', (e) => {
  // "Same as billing address" hides the shipping address fields
  if (e.target.dataset && e.target.dataset.toggleTarget) {
    const t = document.querySelector(e.target.dataset.toggleTarget);
    if (t) t.hidden = e.target.checked;
  }
  if (e.target.name === 'method_code') syncPaymentFields();
  if (e.target.name === 'address_id') {
    const opt = e.target.selectedOptions ? e.target.selectedOptions[0] : null;
    const box = document.querySelector('[name=delivery_address]');
    if (opt && box && opt.dataset.address) {
      box.value = opt.dataset.address;
      document.querySelector('[name=recipient_name]').value = opt.dataset.name || '';
      document.querySelector('[name=recipient_phone]').value = opt.dataset.phone || '';
    }
  }
});
document.addEventListener('DOMContentLoaded', syncPaymentFields);

// Print buttons
document.addEventListener('click', (e) => { if (e.target.closest('[data-print]')) window.print(); });

// Add to cart in place: no reload, the page keeps its scroll position. Falls back to a normal form post.
function showToast(message, ok, link) {
  let box = document.querySelector('.toast-stack');
  if (!box) { box = document.createElement('div'); box.className = 'toast-stack'; box.setAttribute('role', 'status'); box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
  const t = document.createElement('div');
  t.className = 'toast ' + (ok ? 'toast-ok' : 'toast-error');
  t.textContent = message;
  if (link) { const a = document.createElement('a'); a.href = link; a.textContent = 'View cart'; t.appendChild(a); }
  box.appendChild(t);
  setTimeout(() => { t.classList.add('toast-hide'); setTimeout(() => t.remove(), 400); }, 3500);
}
function setCartCount(n) {
  document.querySelectorAll('a.icon-btn[aria-label="Cart"]').forEach((a) => {
    let c = a.querySelector('.count');
    if (!c) { c = document.createElement('span'); c.className = 'count'; a.appendChild(c); }
    c.textContent = n;
    c.hidden = !n;
    c.classList.remove('bump'); void c.offsetWidth; c.classList.add('bump');
  });
}
document.addEventListener('submit', async (e) => {
  const form = e.target.closest('form[data-ajax-cart]');
  if (!form || e.defaultPrevented || !window.fetch) return;
  e.preventDefault();
  const btn = form.querySelector('button[type=submit]');
  const label = btn ? btn.innerHTML : '';
  if (btn) { btn.disabled = true; btn.textContent = 'Adding…'; }
  try {
    const body = new FormData(form);
    body.append('ajax', '1');
    const res = await fetch(form.getAttribute('action'), { method: 'POST', body, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
    const data = await res.json();
    showToast(data.message, data.ok, data.ok ? data.cart_url : null);
    if (data.ok) setCartCount(data.count);
    if (btn) { if (data.ok) btn.textContent = 'Added ✓'; else btn.innerHTML = label; }
  } catch (err) {
    form.removeAttribute('data-ajax-cart');
    form.submit(); // network or session problem: use the normal post
    return;
  }
  setTimeout(() => { if (btn) { btn.disabled = false; btn.innerHTML = label; } }, 1200);
});

// A dialog whose save failed opens again, showing the error and the values typed.
document.querySelectorAll('dialog[data-reopen]').forEach((d) => { if (d.showModal) d.showModal(); });

// Adjust stock dialog: show only the fields that fit Add or Remove, a "now -> after" preview, and a block on going below zero.
document.querySelectorAll('[data-stock-preview]').forEach((box) => {
  const form = box.closest('form');
  const onHand = parseFloat(box.dataset.onHand) || 0;
  const unit = box.dataset.unit || '';
  const afterEl = box.querySelector('[data-after]');
  const msg = box.querySelector('[data-preview-msg]');
  const noExpiry = form.querySelector('[data-no-expiry]');
  const expiry = form.querySelector('[data-expiry]');
  const reason = form.querySelector('[name=out_reason]');
  const notes = form.querySelector('[data-notes]');
  const num = (el) => parseFloat(String(el?.value || '').replace(/,/g, '')) || 0;
  const update = () => {
    const out = form.querySelector('[name=direction]:checked')?.value === 'out';
    form.querySelectorAll('[data-direction-panel]').forEach((p) => {
      const on = p.dataset.directionPanel === (out ? 'out' : 'in');
      p.hidden = !on;
      p.querySelectorAll('input, select, textarea').forEach((i) => { i.disabled = !on; });
    });
    const qty = form.querySelector(out ? '[name=out_qty]' : '[name=in_qty]');
    const n = num(qty);
    const hasThreshold = num(form.querySelector('[name=threshold]')) > 0 || (form.querySelector('[name=threshold]')?.value || '') !== '';
    form.querySelectorAll('[data-required]').forEach((i) => { i.required = !i.disabled && !(hasThreshold && n === 0); });
    if (expiry) {
      const skip = noExpiry?.checked || n === 0;
      expiry.disabled = out || !!noExpiry?.checked;
      expiry.required = !expiry.disabled && !skip;
    }
    if (notes) notes.required = out && reason?.value === 'other';
    const after = onHand + (out ? -n : n);
    qty.max = out ? onHand : '';
    qty.setCustomValidity(out && n > onHand ? `Only ${onHand.toLocaleString()} ${unit} on hand. You cannot remove more than that.` : '');
    afterEl.textContent = `${after.toLocaleString()} ${unit}`;
    box.classList.toggle('is-in', n > 0 && !out);
    box.classList.toggle('is-out', n > 0 && out && after >= 0);
    box.classList.toggle('is-bad', after < 0);
    msg.textContent = after < 0 ? `Not allowed: only ${onHand.toLocaleString()} ${unit} on hand.`
      : n ? (out ? `Removing ${n.toLocaleString()} ${unit}` : `Adding ${n.toLocaleString()} ${unit}`) : 'Type a quantity to see the new count.';
    const submit = form.querySelector('button[type=submit]');
    if (submit) submit.disabled = after < 0;
  };
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  update();
});

// Show the B2B fields only when the product is sold to partners; show the photo chosen before saving.
document.querySelectorAll('[data-toggle-target]').forEach((cb) => {
  const target = document.getElementById(cb.dataset.toggleTarget);
  const sync = () => {
    target.hidden = !cb.checked;
    target.querySelectorAll('input').forEach((i) => { i.disabled = !cb.checked; });
  };
  cb.addEventListener('change', sync);
  sync();
});
document.querySelectorAll('input[type=file][data-preview]').forEach((input) => {
  input.addEventListener('change', () => {
    const img = document.getElementById(input.dataset.preview);
    const f = input.files && input.files[0];
    if (img && f) { img.src = URL.createObjectURL(f); img.hidden = false; }
  });
});

// Eye button inside password boxes: show / hide the password.
document.addEventListener('click', (e) => {
  const btn = e.target.closest('[data-pw-toggle]');
  if (!btn) return;
  e.preventDefault();
  const input = document.getElementById(btn.dataset.pwToggle);
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.querySelector('.pw-show').hidden = show;
  btn.querySelector('.pw-hide').hidden = !show;
  const label = show ? 'Hide password' : 'Show password';
  btn.setAttribute('aria-label', label);
  btn.title = label;
  btn.setAttribute('aria-pressed', String(show));
  input.focus();
});

// "Confirm password" boxes: say right away whether the two passwords match, and block submit if they don't.
document.querySelectorAll('input[data-match]').forEach((confirmBox) => {
  const original = document.getElementById(confirmBox.dataset.match);
  const hint = confirmBox.closest('label').querySelector('.pw-match');
  const check = () => {
    const mismatch = confirmBox.value !== '' && confirmBox.value !== original.value;
    confirmBox.setCustomValidity(mismatch ? 'The passwords do not match.' : '');
    if (!hint) return;
    hint.textContent = confirmBox.value === '' ? '' : mismatch ? '✗ The passwords do not match' : '✓ Passwords match';
    hint.className = 'pw-match ' + (mismatch ? 'bad' : 'good');
  };
  confirmBox.addEventListener('input', check);
  original.addEventListener('input', check);
});

// Quantity steppers: − on the left, + on the right. Never below the box's minimum or above its maximum.
document.addEventListener('click', (e) => {
  const btn = e.target.closest('.qty-btn');
  if (!btn) return;
  e.preventDefault();
  const input = btn.parentElement.querySelector('input');
  if (!input || input.disabled) return;
  const min = input.min === '' ? 0 : parseFloat(input.min);
  const max = input.max === '' ? Infinity : parseFloat(input.max);
  const cur = parseFloat(input.value) || 0;
  let next = cur + parseFloat(btn.dataset.step);
  if (input.value === '' && btn.dataset.step === '1') next = Math.max(min, 1);
  input.value = String(Math.min(max, Math.max(min, next)));
  input.dispatchEvent(new Event('input', { bubbles: true }));
  input.dispatchEvent(new Event('change', { bubbles: true }));
});

// QR codes for e-payments: the server writes the QR Ph text in data-qr; draw it as a crisp SVG (works when printed too).
function drawPaymentQrs() {
  if (typeof qrcode !== 'function') return;
  document.querySelectorAll('.pay-qr[data-qr]:not([data-drawn])').forEach((el) => {
    const qr = qrcode(0, 'M');
    qr.addData(el.dataset.qr);
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    el.dataset.drawn = '1';
  });
}
drawPaymentQrs();
// B2B Pay dialog: show the bank-transfer QR only when Bank transfer is chosen (no QR for cheques).
document.addEventListener('change', (e) => {
  if (!e.target.matches || !e.target.matches('select[data-qr-select]')) return;
  e.target.closest('form').querySelectorAll('[data-qr-method]').forEach((box) => { box.hidden = box.dataset.qrMethod !== e.target.value; });
});

// Simulated e-wallet: while a payment QR is on screen, check every few seconds whether it was paid on the phone.
// Once paid, show it and fill in the reference number (the customer can still change it).
function pollWalletPayments() {
  document.querySelectorAll('.pay-qr-box[data-wallet-status]:not([data-wallet-paid])').forEach((box) => {
    if (box.hidden || box.offsetParent === null || box.dataset.walletBusy) return;
    box.dataset.walletBusy = '1';
    fetch(box.dataset.walletStatus, { credentials: 'same-origin', cache: 'no-store' })
      .then((r) => r.json())
      .then((d) => {
        if (!d || !d.paid) return;
        box.dataset.walletPaid = '1';
        const msg = box.querySelector('[data-wallet-msg]');
        if (msg) {
          msg.textContent = 'Payment received: ' + d.amount + ' via ' + d.method + ' (simulation). Reference No. ' + d.reference_display;
          msg.hidden = false;
        }
        const input = box.closest('form') && box.closest('form').querySelector('[name=external_reference]');
        if (input && input.value.trim() === '') {
          input.value = d.reference;
          input.dispatchEvent(new Event('input', { bubbles: true }));
        }
      })
      .catch(() => {})
      .finally(() => { delete box.dataset.walletBusy; });
  });
}
if (document.querySelector('.pay-qr-box[data-wallet-status]')) {
  pollWalletPayments();
  setInterval(() => { if (!document.hidden) pollWalletPayments(); }, 3000);
}

// Stock limit on quantity boxes: warn as soon as more than the available stock is typed, and block the form
// (the browser refuses to send a box with a custom error). The + button stops at the stock.
function checkStockLimit(input) {
  const field = input.closest('.qty-field');
  if (!field || input.max === '') return;
  const max = parseFloat(input.max);
  const n = parseFloat(String(input.value).replace(/,/g, '')) || 0;
  const over = n > max;
  const warn = field.querySelector('.qty-warn');
  const msg = max <= 0 ? 'Out of stock.' : `Only ${max.toLocaleString()} available. Please lower the quantity.`;
  input.setCustomValidity(over ? msg : '');
  field.classList.toggle('is-over', over);
  if (warn) { warn.textContent = over ? msg : ''; warn.hidden = !over; }
  const plus = field.querySelector('.qty-btn[data-step="1"]');
  if (plus && !input.disabled) plus.disabled = n >= max;
}
document.addEventListener('input', (e) => { if (e.target.matches && e.target.matches('.qty-field .qty-input')) checkStockLimit(e.target); });
document.querySelectorAll('.qty-field .qty-input').forEach(checkStockLimit);
