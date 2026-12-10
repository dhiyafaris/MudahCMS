// Gallery Showcase — Pure Vanilla JS Category Filter & Accessible Lightbox
document.addEventListener('DOMContentLoaded', () => {
    const filterButtons = Array.from(document.querySelectorAll('.gal-filter-btn'));
    const cards = Array.from(document.querySelectorAll('.gal-card'));
    const lightbox = document.getElementById('gal-lightbox');
    const lbImg = document.getElementById('gal-lb-img');
    const lbTitle = document.getElementById('gal-lb-title');
    const lbCaption = document.getElementById('gal-lb-caption');
    const lbClose = document.getElementById('gal-lb-close');
    const lbPrev = document.getElementById('gal-lb-prev');
    const lbNext = document.getElementById('gal-lb-next');

    let activeIndex = 0;

    function visibleCards() {
        return cards.filter((c) => !c.hidden);
    }

    filterButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-filter') || 'all';
            filterButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
            cards.forEach((card) => {
                const cat = card.getAttribute('data-category') || '';
                card.hidden = target !== 'all' && cat !== target;
            });
        });
    });

    function openLightbox(idx) {
        const list = visibleCards();
        if (!lightbox || list.length === 0) return;
        activeIndex = (idx + list.length) % list.length;
        const card = list[activeIndex];
        lbImg.src = card.getAttribute('data-src') || '';
        lbImg.alt = card.getAttribute('data-title') || '';
        lbTitle.textContent = card.getAttribute('data-title') || '';
        lbCaption.textContent = card.getAttribute('data-caption') || '';
        lightbox.hidden = false;
    }

    cards.forEach((card) => {
        const trigger = card.querySelector('.gal-card-trigger');
        if (trigger) {
            trigger.addEventListener('click', () => {
                const list = visibleCards();
                const idx = list.indexOf(card);
                openLightbox(idx >= 0 ? idx : 0);
            });
        }
    });

    if (lbClose) lbClose.addEventListener('click', () => { lightbox.hidden = true; });
    if (lbPrev) lbPrev.addEventListener('click', () => openLightbox(activeIndex - 1));
    if (lbNext) lbNext.addEventListener('click', () => openLightbox(activeIndex + 1));
    if (lightbox) {
        lightbox.addEventListener('click', (e) => {
            if (e.target === lightbox) lightbox.hidden = true;
        });
    }
    document.addEventListener('keydown', (e) => {
        if (!lightbox || lightbox.hidden) return;
        if (e.key === 'Escape') lightbox.hidden = true;
        if (e.key === 'ArrowLeft') openLightbox(activeIndex - 1);
        if (e.key === 'ArrowRight') openLightbox(activeIndex + 1);
    });
});
