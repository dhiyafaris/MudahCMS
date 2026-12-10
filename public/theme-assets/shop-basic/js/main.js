// Shop Basic — Zero-Dependency Vanilla JS Cart & Checkout Drawer
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('shop-catalog-root');
    const drawer = document.getElementById('shop-drawer');
    const backdrop = document.getElementById('shop-drawer-backdrop');
    const cartToggle = document.getElementById('shop-cart-toggle');
    const cartClose = document.getElementById('shop-drawer-close');
    const badge = document.getElementById('shop-cart-badge');
    const itemsBox = document.getElementById('shop-cart-items');
    const checkoutPanel = document.getElementById('shop-checkout-panel');
    const totalEl = document.getElementById('shop-cart-total');
    const form = document.getElementById('shop-checkout-form');
    const errEl = document.getElementById('shop-checkout-error');
    const successEl = document.getElementById('shop-order-success');
    const submitBtn = document.getElementById('shop-submit-btn');

    const currency = root ? (root.getAttribute('data-currency') || 'RM') : 'RM';
    const checkoutUrl = root ? (root.getAttribute('data-checkout-url') || '/cms-shop/checkout') : '/cms-shop/checkout';
    const csrf = root ? (root.getAttribute('data-csrf') || '') : '';

    let cart = [];
    try {
        cart = JSON.parse(localStorage.getItem('mudah_shop_cart') || '[]');
        if (!Array.isArray(cart)) cart = [];
    } catch (_) {
        cart = [];
    }

    function saveCart() {
        try { localStorage.setItem('mudah_shop_cart', JSON.stringify(cart)); } catch (_) {}
    }

    function formatSen(sen) {
        return currency + ' ' + (sen / 100).toFixed(2);
    }

    function openDrawer() {
        if (!drawer || !backdrop) return;
        drawer.hidden = false;
        backdrop.hidden = false;
        renderCart();
    }

    function closeDrawer() {
        if (!drawer || !backdrop) return;
        drawer.hidden = true;
        backdrop.hidden = true;
    }

    function renderCart() {
        const count = cart.reduce((sum, item) => sum + item.qty, 0);
        if (badge) badge.textContent = String(count);

        if (!itemsBox || !checkoutPanel) return;

        if (cart.length === 0) {
            itemsBox.innerHTML = '<p style="opacity:.7;text-align:center;padding:24px 0;">Your cart is empty. Add products from the catalog.</p>';
            checkoutPanel.hidden = true;
            return;
        }

        let totalSen = 0;
        itemsBox.innerHTML = '';
        cart.forEach((item) => {
            totalSen += item.price_sen * item.qty;
            const row = document.createElement('div');
            row.className = 'cart-row';

            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = item.name;
            const sub = document.createElement('div');
            sub.style.fontSize = '0.84rem';
            sub.style.opacity = '0.75';
            sub.textContent = formatSen(item.price_sen) + ' each';
            info.appendChild(title);
            info.appendChild(sub);

            const controls = document.createElement('div');
            controls.className = 'cart-qty';
            const dec = document.createElement('button');
            dec.type = 'button';
            dec.textContent = '−';
            dec.addEventListener('click', () => updateQty(item.product_id, -1));

            const qtySpan = document.createElement('span');
            qtySpan.textContent = String(item.qty);

            const inc = document.createElement('button');
            inc.type = 'button';
            inc.textContent = '+';
            inc.addEventListener('click', () => updateQty(item.product_id, 1));

            controls.appendChild(dec);
            controls.appendChild(qtySpan);
            controls.appendChild(inc);

            row.appendChild(info);
            row.appendChild(controls);
            itemsBox.appendChild(row);
        });

        if (totalEl) totalEl.textContent = formatSen(totalSen);
        checkoutPanel.hidden = false;
    }

    function updateQty(productId, delta) {
        const found = cart.find((i) => i.product_id === productId);
        if (!found) return;
        found.qty += delta;
        if (found.qty <= 0) {
            cart = cart.filter((i) => i.product_id !== productId);
        }
        saveCart();
        renderCart();
    }

    // Category filter buttons
    const filterBtns = Array.from(document.querySelectorAll('[data-shop-filter]'));
    const productCards = Array.from(document.querySelectorAll('.product-card[data-product-category]'));
    filterBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const cat = btn.getAttribute('data-shop-filter') || 'all';
            filterBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
            productCards.forEach((card) => {
                card.hidden = cat !== 'all' && card.getAttribute('data-product-category') !== cat;
            });
        });
    });

    // Add to Cart buttons
    document.querySelectorAll('[data-add-cart]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = parseInt(btn.getAttribute('data-id') || '0', 10);
            const name = btn.getAttribute('data-name') || 'Product';
            const priceSen = parseInt(btn.getAttribute('data-price-sen') || '0', 10);
            if (!id) return;

            const existing = cart.find((i) => i.product_id === id);
            if (existing) {
                existing.qty += 1;
            } else {
                cart.push({ product_id: id, name, price_sen: priceSen, qty: 1 });
            }
            saveCart();
            if (successEl) successEl.hidden = true;
            openDrawer();
        });
    });

    if (cartToggle) cartToggle.addEventListener('click', openDrawer);
    if (cartClose) cartClose.addEventListener('click', closeDrawer);
    if (backdrop) backdrop.addEventListener('click', closeDrawer);

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (cart.length === 0) return;

            if (errEl) errEl.hidden = true;
            if (submitBtn) submitBtn.disabled = true;

            const fd = new FormData(form);
            const payload = {
                customer_name: fd.get('customer_name'),
                customer_phone: fd.get('customer_phone'),
                customer_address: fd.get('customer_address'),
                notes: fd.get('notes'),
                payment_method: fd.get('payment_method'),
                hp_website: fd.get('hp_website'),
                items: cart.map((i) => ({ product_id: i.product_id, qty: i.qty })),
            };

            try {
                const res = await fetch(checkoutUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                });
                const data = await res.json();

                if (!res.ok || !data.ok) {
                    throw new Error(data.message || 'Unable to place order. Please check your details.');
                }

                cart = [];
                saveCart();
                renderCart();
                form.reset();

                if (successEl) {
                    successEl.innerHTML = '';
                    const h = document.createElement('h3');
                    h.style.margin = '0 0 8px';
                    h.textContent = 'Order ' + data.order_number + ' Confirmed!';
                    const p = document.createElement('p');
                    p.style.margin = '0 0 12px';
                    p.textContent = 'Total: ' + data.total_formatted;
                    successEl.appendChild(h);
                    successEl.appendChild(p);

                    const pay = data.payment || {};
                    if (pay.method === 'duitnow_qr') {
                        if (pay.duitnow_qr) {
                            const qr = document.createElement('img');
                            qr.src = pay.duitnow_qr;
                            qr.alt = 'DuitNow QR';
                            qr.style.maxWidth = '200px';
                            qr.style.margin = '0 auto 12px';
                            qr.style.borderRadius = '8px';
                            successEl.appendChild(qr);
                        }
                        if (pay.bank_name || pay.bank_account) {
                            const bank = document.createElement('p');
                            bank.style.margin = '0 0 12px';
                            bank.textContent = [pay.bank_name, pay.bank_account, pay.bank_holder].filter(Boolean).join(' • ');
                            successEl.appendChild(bank);
                        }
                    }

                    if (pay.whatsapp_url) {
                        const wa = document.createElement('a');
                        wa.href = pay.whatsapp_url;
                        wa.target = '_blank';
                        wa.rel = 'noopener noreferrer';
                        wa.className = 'shop-btn shop-btn-primary shop-btn-full';
                        wa.style.display = 'inline-block';
                        wa.style.textAlign = 'center';
                        wa.textContent = 'Send Order on WhatsApp →';
                        successEl.appendChild(wa);
                    }
                    successEl.hidden = false;
                }
            } catch (err) {
                if (errEl) {
                    errEl.textContent = err.message || 'Checkout failed.';
                    errEl.hidden = false;
                }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    renderCart();
});
