/**
 * Starter Theme JavaScript — Pure Vanilla JS (Zero Dependencies)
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
