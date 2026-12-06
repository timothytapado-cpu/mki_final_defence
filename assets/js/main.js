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

  // Fill the login form from the demo account list
  const demo = e.target.closest('[data-demo-email]');
  if (demo) {
    const form = document.querySelector('#login-form');
    form.querySelector('[name=email]').value = demo.dataset.demoEmail;
    form.querySelector('[name=password]').value = demo.dataset.demoPassword;
  }

  // Close open dropdown menus when clicking elsewhere
  document.querySelectorAll('details.menu[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
});

// Ask before destructive one-click actions
document.addEventListener('submit', (e) => {
  const msg = e.target.dataset.confirm;
  if (msg && !window.confirm(msg)) e.preventDefault();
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
