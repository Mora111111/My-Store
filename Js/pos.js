(() => {
  document.querySelector('[data-pos-print]')?.addEventListener('click', () => window.print());
  const register = document.querySelector('[data-pos-register]');
  if (!register) return;

  const { catalog, labels } = JSON.parse(document.getElementById('pos-data').textContent);
  const byId = id => document.getElementById(id);
  const results = byId('pos-catalog');
  const search = byId('pos-search');
  const category = byId('pos-category');
  const more = byId('pos-more');
  const cart = new Map();
  const cartPanel = byId('pos-cart');
  const form = byId('pos-checkout');
  const fields = form.elements;
  const submit = form.querySelector('[type="submit"]');
  const message = byId('pos-message');
  const receipt = byId('pos-receipt');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  let limit = 36;
  let busy = false;
  let checkoutKey = null;

  const cents = value => {
    const parts = /^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/.exec(value);
    return parts ? Number(parts[1]) * 100 + Number((parts[2] || '').padEnd(2, '0')) : null;
  };

  const money = amount => window.formatMoneyNumber(amount / 100);
  const productTitle = row => row.label ? row.title + ' · ' + row.label : row.title;
  const create = (tag, value, className) => {
    const element = document.createElement(tag);
    if (value !== null) element.textContent = value;
    if (className) element.className = className;
    return element;
  };

  const control = (value, label, action, disabled = false) => {
    const button = create('button', value, 'btn-update');
    button.type = 'button';
    button.disabled = disabled;
    button.setAttribute('aria-label', label);
    button.addEventListener('click', action);
    return button;
  };

  function renderCatalog() {
    const query = search.value.trim().toLocaleLowerCase();
    const matches = catalog.filter(row => (!category.value || row.category === category.value) && row.search.toLocaleLowerCase().includes(query));
    const cards = matches.slice(0, limit).map(row => {
      const index = row.index;
      const button = control(null, productTitle(row), () => change(index, 1), row.stock <= (cart.get(index) || 0));
      button.classList.add('pos-product');
      const image = create('img', null);
      image.loading = 'lazy';
      image.alt = '';
      image.width = 96;
      image.height = 72;
      image.src = row.image;
      button.append(image, create('strong', productTitle(row)), create('small', row.stock ? labels.stock + ' ' + row.stock : labels.out,
        'badge ' + (row.stock ? 'badge-success' : 'badge-warning')),
        create('bdi', window.formatMoneyNumber(row.price) + ' ' + labels.currency));
      return button;
    });
    results.replaceChildren(...(cards.length ? cards : [create('p', labels.none, 'pos-empty')]));
    more.hidden = matches.length <= limit;
  }

  function change(index, delta) {
    if (busy) return;
    const quantity = Math.min(catalog[index].stock, 99, (cart.get(index) || 0) + delta);
    if (Math.max(0, quantity) !== (cart.get(index) || 0)) checkoutKey = null;
    if (quantity > 0) cart.set(index, quantity);
    else cart.delete(index);
    renderCart();
    renderCatalog();
  }

  function renderCart() {
    const rows = [...cart].map(([index, quantity]) => {
      const product = catalog[index];
      const row = create('div', null, 'pos-cart-row');
      const actions = create('div', null, 'pos-cart-actions');
      actions.append(control('−', labels.minus, () => change(index, -1)), create('bdi', quantity),
        control('+', labels.plus, () => change(index, 1), quantity >= Math.min(99, product.stock)),
        control('×', labels.remove, () => change(index, -quantity)));
      row.append(create('span', productTitle(product)), create('bdi', money(cents(product.price) * quantity)), actions);
      return row;
    });
    cartPanel.replaceChildren(...(rows.length ? rows : [create('p', labels.empty, 'pos-empty')]));
    totals();
  }

  function totals() {
    const subtotal = [...cart].reduce((sum, [index, qty]) => sum + cents(catalog[index].price) * qty, 0);
    const discount = cents(fields.discount.value || '0');
    const valid = discount !== null && discount <= subtotal;
    const total = Math.max(0, subtotal - (discount ?? 0));
    const cash = fields.payment_method.value === 'pos_cash';
    const tender = cents(fields.tender.value || '0') ?? 0;
    fields.discount.max = money(subtotal);
    byId('pos-subtotal').value = money(subtotal);
    byId('pos-total').value = money(total);
    byId('pos-tender-field').hidden = !cash;
    byId('pos-change-field').hidden = !cash;
    byId('pos-change').value = money(Math.max(0, tender - total));
    submit.disabled = busy || !cart.size || !valid;
  }

  catalog.forEach((row, index) => { row.index = index; });
  search.addEventListener('input', () => { limit = 36; renderCatalog(); });
  category.addEventListener('change', () => { limit = 36; renderCatalog(); });
  more.addEventListener('click', () => { limit += 36; renderCatalog(); });
  form.addEventListener('input', totals);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !cart.size || !form.reportValidity()) return;
    busy = true;
    totals();
    message.hidden = true;
    receipt.hidden = true;
    const payload = {
      shift_id: register.dataset.shift,
      items: [...cart].map(([index, quantity]) => ({ id: catalog[index].id, variant_id: catalog[index].variant_id, quantity })),
      customer_name: fields.customer_name.value,
      customer_phone: fields.customer_phone.value,
      discount: fields.discount.value || '0',
      payment_method: fields.payment_method.value,
    };

    try {
      checkoutKey ??= Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
      payload.idempotency_key = checkoutKey;
      const response = await fetch('/admin/pos/checkout', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        message.textContent = result.message || result.error || labels.failed;
        return;
      }
      for (const [index, quantity] of cart) catalog[index].stock -= quantity;
      cart.clear();
      checkoutKey = null;
      form.reset();
      message.textContent = labels.sold + ' ' + result.order_code + ' · ' + window.formatMoneyNumber(result.total) + ' ' + labels.currency;
      receipt.href = result.receipt_url;
      receipt.hidden = false;
    } catch {
      message.textContent = labels.failed;
    } finally {
      busy = false;
      message.hidden = false;
      renderCart();
      renderCatalog();
    }
  });
  renderCart();
  renderCatalog();
})();
