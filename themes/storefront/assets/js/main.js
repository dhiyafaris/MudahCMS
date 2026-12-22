/**
 * Storefront theme: opens and closes the menu on small screens. No dependencies.
 */
(function () {
    'use strict';

    const toggle = document.getElementById('theme-nav-toggle');
    const nav = document.getElementById('theme-nav');

    if (toggle && nav) {
        toggle.addEventListener('click', () => {
            const isOpen = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }
})();
