/**
 * Mudah CMS — Lightweight Vanilla JS for All-in-One Sections
 * Powers Gallery Filters + Lightbox and Products Cart + WhatsApp/DuitNow Checkout.
 */
(function () {
    'use strict';

    // Open/close for the lightbox and cart drawer: focus moves into the dialog, Tab stays inside,
    // Escape closes it, and focus returns to whatever opened it.
    const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]):not([tabindex="-1"]), select, textarea, [tabindex]:not([tabindex="-1"])';
    function modal(el) {
        let opener = null;
        const visible = () => Array.from(el.querySelectorAll(FOCUSABLE)).filter((n) => n.offsetParent !== null);
        el.addEventListener('keydown', (e) => {
            if (el.hidden) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                close();
            } else if (e.key === 'Tab') {
                const items = visible();
                if (!items.length) return;
                const first = items[0];
                const last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });
        function open() {
            if (el.hidden) opener = document.activeElement;
            el.hidden = false;
            const target = el.querySelector('[data-mc-autofocus]') || visible()[0];
            if (target) target.focus();
        }
        function close() {
            el.hidden = true;
            if (opener && typeof opener.focus === 'function') opener.focus();
            opener = null;
        }
        return { open, close };
    }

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
        const lbCategory = document.getElementById('mc-lb-category');
        const lbCounter = document.getElementById('mc-lb-counter');
        const prevBtn = lightbox.querySelector('[data-mc-lb-prev]');
        const nextBtn = lightbox.querySelector('[data-mc-lb-next]');

        let lbItems = [];
        let lbIndex = 0;
        const lbModal = modal(lightbox);

        const renderLightboxAt = (idx) => {
            if (!lbItems.length) return;
            lbIndex = ((idx % lbItems.length) + lbItems.length) % lbItems.length;
            const el = lbItems[lbIndex];
            lbImg.src = el.dataset.mcLightboxSrc || '';
            lbImg.alt = el.dataset.mcLightboxTitle || '';
            lbTitle.textContent = el.dataset.mcLightboxTitle || '';
            lbCaption.textContent = el.dataset.mcLightboxCaption || '';
            if (lbCategory) {
                const cat = el.dataset.mcLightboxCategory || '';
                lbCategory.textContent = cat;
                lbCategory.hidden = cat === '';
            }
            if (lbCounter) {
                lbCounter.textContent = `${lbIndex + 1} / ${lbItems.length}`;
                lbCounter.hidden = lbItems.length <= 1;
            }
            const showNav = lbItems.length > 1;
            if (prevBtn) prevBtn.hidden = !showNav;
            if (nextBtn) nextBtn.hidden = !showNav;
        };

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('[data-mc-lightbox-src]');
            if (trigger) {
                if (trigger.closest('[data-builder-section]')) return;
                const scope = trigger.closest('[data-mc-gallery-grid]') || document;
                lbItems = Array.from(scope.querySelectorAll('[data-mc-lightbox-src]')).filter((el) => {
                    const card = el.closest('.mc-gal-card');
                    return !card || !card.hidden;
                });
                const idx = lbItems.indexOf(trigger);
                renderLightboxAt(idx >= 0 ? idx : 0);
                lbModal.open();
                return;
            }
            if (e.target.closest('[data-mc-lb-prev]')) {
                renderLightboxAt(lbIndex - 1);
                return;
            }
            if (e.target.closest('[data-mc-lb-next]')) {
                renderLightboxAt(lbIndex + 1);
                return;
            }
            if (e.target === lightbox || e.target.closest('[data-mc-lb-close]')) {
                lbModal.close();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (lightbox.hidden) return;
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                renderLightboxAt(lbIndex - 1);
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                renderLightboxAt(lbIndex + 1);
            }
        });

        let touchStartX = 0;
        lightbox.addEventListener('touchstart', (e) => {
            if (e.changedTouches && e.changedTouches[0]) {
                touchStartX = e.changedTouches[0].screenX;
            }
        }, { passive: true });
        lightbox.addEventListener('touchend', (e) => {
            if (!e.changedTouches || !e.changedTouches[0] || lbItems.length <= 1) return;
            const dx = e.changedTouches[0].screenX - touchStartX;
            if (Math.abs(dx) > 45) {
                renderLightboxAt(dx > 0 ? lbIndex - 1 : lbIndex + 1);
            }
        }, { passive: true });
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
    const drawerModal = modal(drawer);

    function renderCart() {
        const totalQty = cart.reduce((acc, it) => acc + it.qty, 0);
        const totalSen = cart.reduce((acc, it) => acc + it.price * it.qty, 0);

        document.querySelectorAll('[data-mc-cart-count]').forEach((el) => {
            el.textContent = String(totalQty);
        });
        cartTotalEl.textContent = currency + ' ' + (totalSen / 100).toFixed(2);

        if (cart.length === 0) {
            const empty = document.createElement('p');
            empty.style.cssText = 'text-align:center;opacity:0.65;';
            empty.textContent = drawer.dataset.emptyLabel || 'Your cart is empty.';
            cartItemsEl.replaceChildren(empty);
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
            drawerModal.open();
            return;
        }
        if (e.target.closest('[data-mc-open-cart]')) {
            if (e.target.closest('[data-builder-section]')) return;
            renderCart();
            drawerModal.open();
            return;
        }
        if (e.target === drawer || e.target.closest('[data-mc-close-cart]')) {
            drawerModal.close();
        }
    });

    // After an order: the bank / DuitNow details to pay, and a button that sends the order on WhatsApp.
    function showPaymentSteps(data) {
        const pay = data.payment || {};
        const add = (tag, text, className) => {
            const el = document.createElement(tag);
            if (text) el.textContent = text;
            if (className) el.className = className;
            checkoutMsg.appendChild(el);
            return el;
        };

        checkoutMsg.replaceChildren();
        add('strong', data.message || drawer.dataset.placedLabel || 'Order placed!');

        if (pay.method === 'duitnow_qr') {
            let labels = {};
            try { labels = JSON.parse(drawer.dataset.bankLabels || '{}'); } catch (err) { labels = {}; }
            if (pay.duitnow_qr) {
                const img = add('img', '', 'mc-pay-qr');
                img.src = pay.duitnow_qr;
                img.alt = 'DuitNow QR';
            }
            ['bank_name', 'bank_account', 'bank_holder'].forEach((key) => {
                if (pay[key]) add('div', (labels[key] || key) + ': ' + pay[key]);
            });
            if (labels.hint) add('small', labels.hint);
        }

        if (pay.whatsapp_url) {
            const link = add('a', drawer.dataset.waLabel || 'WhatsApp', 'mc-btn mc-btn-primary mc-btn-full');
            link.href = pay.whatsapp_url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
        }

        if (data.status_url) {
            const status = add('a', drawer.dataset.statusLabel || 'Order status', 'mc-btn mc-btn-full');
            status.href = data.status_url;
            status.target = '_blank';
            status.rel = 'noopener noreferrer';
        }

        checkoutMsg.hidden = false;

        if (pay.redirect_url) {
            window.open(pay.redirect_url, '_blank', 'noopener');
        }
    }

    if (checkoutForm) {
        const sendBtn = checkoutForm.querySelector('[type="submit"]');
        // One key per order: sending the same order again (a second click, a lost connection) returns
        // the first one. Any change to the cart or the details makes it a new order.
        let sentOrder = '';
        let orderKey = '';
        let sending = false;

        checkoutForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (cart.length === 0 || sending) return;

            checkoutMsg.hidden = true;
            checkoutMsg.classList.remove('is-error');

            const fd = new FormData(checkoutForm);
            const payload = {
                customer_name: fd.get('customer_name'),
                customer_phone: fd.get('customer_phone'),
                customer_email: fd.get('customer_email') || null,
                customer_address: fd.get('customer_address'),
                payment_method: fd.get('payment_method') || 'whatsapp',
                _hp_website: fd.get('_hp_website') || '',
                items: cart.map((i) => ({ product_id: i.id, qty: i.qty })),
            };

            const thisOrder = JSON.stringify(payload);
            if (thisOrder !== sentOrder) {
                sentOrder = thisOrder;
                orderKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
            }
            payload.checkout_key = orderKey;

            sending = true;
            if (sendBtn) sendBtn.disabled = true;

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
                if (!res.ok) throw new Error(data.message || drawer.dataset.failedLabel || 'Checkout failed.');

                sentOrder = '';
                cart = [];
                renderCart();
                showPaymentSteps(data);
            } catch (err) {
                checkoutMsg.textContent = err.message || drawer.dataset.failedLabel || 'Checkout failed.';
                checkoutMsg.classList.add('is-error');
                checkoutMsg.hidden = false;
            } finally {
                sending = false;
                if (sendBtn) sendBtn.disabled = false;
            }
        });
    }
})();
