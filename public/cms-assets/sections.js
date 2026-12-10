/**
 * Mudah CMS — Lightweight Vanilla JS for All-in-One Sections
 * Powers Gallery Filters + Lightbox and Products Cart + WhatsApp/DuitNow Checkout.
 */
(function () {
    'use strict';

    // 1. Gallery Filters + Lightbox
    document.querySelectorAll('[data-mc-gallery-filters]').forEach((bar) => {
        const section = bar.closest('section');
        const grid = section && section.querySelector('[data-mc-gallery-grid]');
        if (!grid) return;

        bar.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-filter]');
            if (!btn) return;
            const cat = btn.dataset.filter;
            bar.querySelectorAll('[data-filter]').forEach((b) => b.classList.toggle('is-active', b === btn));
            grid.querySelectorAll('.mc-gal-card').forEach((card) => {
                card.hidden = cat !== 'all' && card.dataset.category !== cat;
            });
        });
    });

    const lightbox = document.getElementById('mc-lightbox');
    if (lightbox) {
        const lbImg = document.getElementById('mc-lb-img');
        const lbTitle = document.getElementById('mc-lb-title');
        const lbCaption = document.getElementById('mc-lb-caption');

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('[data-mc-lightbox-src]');
            if (trigger) {
                if (trigger.closest('[data-builder-section]')) return;
                lbImg.src = trigger.dataset.mcLightboxSrc || '';
                lbTitle.textContent = trigger.dataset.mcLightboxTitle || '';
                lbCaption.textContent = trigger.dataset.mcLightboxCaption || '';
                lightbox.hidden = false;
                return;
            }
            if (e.target === lightbox || e.target.closest('[data-mc-lb-close]')) {
                lightbox.hidden = true;
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !lightbox.hidden) lightbox.hidden = true;
        });
    }

    // 2. Products Filters + Cart Drawer + Checkout
    document.querySelectorAll('[data-mc-shop-filters]').forEach((bar) => {
        const section = bar.closest('section');
        const grid = section && section.querySelector('[data-mc-shop-grid]');
        if (!grid) return;

        bar.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-filter]');
            if (!btn) return;
            const cat = btn.dataset.filter;
            bar.querySelectorAll('[data-filter]').forEach((b) => b.classList.toggle('is-active', b === btn));
            grid.querySelectorAll('.mc-product-card').forEach((card) => {
                card.hidden = cat !== 'all' && card.dataset.category !== cat;
            });
        });
    });

    const drawer = document.getElementById('mc-cart-drawer');
    if (!drawer) return;

    const cartItemsEl = document.getElementById('mc-cart-items');
    const cartTotalEl = document.getElementById('mc-cart-total-val');
    const checkoutForm = document.getElementById('mc-checkout-form');
    const checkoutMsg = document.getElementById('mc-checkout-msg');
    const currency = drawer.dataset.currency || 'RM';
    const checkoutUrl = drawer.dataset.checkoutUrl;
    const csrf = drawer.dataset.csrf;

    let cart = [];

    function renderCart() {
        const totalQty = cart.reduce((acc, it) => acc + it.qty, 0);
        const totalSen = cart.reduce((acc, it) => acc + it.price * it.qty, 0);

        document.querySelectorAll('[data-mc-cart-count]').forEach((el) => {
            el.textContent = String(totalQty);
        });
        cartTotalEl.textContent = currency + ' ' + (totalSen / 100).toFixed(2);

        if (cart.length === 0) {
            cartItemsEl.innerHTML = '<p style="text-align:center;opacity:0.65;">Your cart is empty.</p>';
            return;
        }

        cartItemsEl.innerHTML = '';
        cart.forEach((it, idx) => {
            const row = document.createElement('div');
            row.className = 'mc-cart-item';
            row.innerHTML =
                '<div class="mc-cart-info"><strong class="mc-cart-name"></strong><div class="mc-cart-price" style="font-size:0.84rem;opacity:0.7;"></div></div>' +
                '<div class="mc-cart-qty"><button type="button" data-dec>-</button><span></span><button type="button" data-inc>+</button></div>';
            row.querySelector('.mc-cart-name').textContent = it.name;
            row.querySelector('.mc-cart-price').textContent = currency + ' ' + ((it.price * it.qty) / 100).toFixed(2);
            row.querySelector('span').textContent = String(it.qty);
            row.querySelector('[data-dec]').addEventListener('click', () => {
                it.qty--;
                if (it.qty <= 0) cart.splice(idx, 1);
                renderCart();
            });
            row.querySelector('[data-inc]').addEventListener('click', () => {
                it.qty++;
                renderCart();
            });
            cartItemsEl.appendChild(row);
        });
    }

    document.addEventListener('click', (e) => {
        const addBtn = e.target.closest('[data-mc-add-cart]');
        if (addBtn) {
            if (addBtn.closest('[data-builder-section]')) return;
            const id = parseInt(addBtn.dataset.id, 10);
            const name = addBtn.dataset.name || 'Item';
            const price = parseInt(addBtn.dataset.price, 10) || 0;
            const existing = cart.find((i) => i.id === id);
            if (existing) existing.qty++;
            else cart.push({ id, name, price, qty: 1 });
            renderCart();
            drawer.hidden = false;
            return;
        }
        if (e.target.closest('[data-mc-open-cart]')) {
            if (e.target.closest('[data-builder-section]')) return;
            renderCart();
            drawer.hidden = false;
            return;
        }
        if (e.target === drawer || e.target.closest('[data-mc-close-cart]')) {
            drawer.hidden = true;
        }
    });

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (cart.length === 0) return;

            checkoutMsg.hidden = true;
            checkoutMsg.classList.remove('is-error');

            const fd = new FormData(checkoutForm);
            const payload = {
                customer_name: fd.get('customer_name'),
                customer_phone: fd.get('customer_phone'),
                customer_address: fd.get('customer_address'),
                payment_method: fd.get('payment_method') || 'whatsapp',
                items: cart.map((i) => ({ product_id: i.id, qty: i.qty })),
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
                if (!res.ok) throw new Error(data.message || 'Checkout failed.');

                cart = [];
                renderCart();
                checkoutMsg.textContent = data.message || 'Order placed!';
                checkoutMsg.hidden = false;

                if (data.payment && data.payment.redirect_url) {
                    window.open(data.payment.redirect_url, '_blank', 'noopener');
                }
            } catch (err) {
                checkoutMsg.textContent = err.message || 'Checkout failed.';
                checkoutMsg.classList.add('is-error');
                checkoutMsg.hidden = false;
            }
        });
    }
})();
