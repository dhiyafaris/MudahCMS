/**
 * Mudah CMS — All-in-One Visual Section Page Builder (Pure Vanilla JS, Zero npm)
 */
(function () {
    'use strict';

    const bootstrapEl = document.getElementById('builder-bootstrap-json');
    if (!bootstrapEl) return;

    const cfg = JSON.parse(bootstrapEl.textContent || '{}');
    const catalog = cfg.catalog || {};
    const linkTargets = Array.isArray(cfg.linkTargets) ? cfg.linkTargets : [];
    const routes = cfg.routes || {};
    const i18n = cfg.i18n || {};
    const uiText = i18n.ui || {};

    // Translated UI text, keyed by the English string (English is the fallback).
    function T(text) {
        return Object.prototype.hasOwnProperty.call(uiText, text) ? uiText[text] : text;
    }

    function escHtml(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    const structureLocked = Boolean(cfg.structureLocked);

    let pageMeta = Object.assign({}, cfg.page);
    let sections = JSON.parse(JSON.stringify(cfg.sections || []));
    let selectedId = sections[0] ? sections[0].id : null;
    let isDirty = false;
    let previewTimer = null;
    let dragFromIndex = null;
    let mediaCallback = null;

    // Undo / Redo history
    const historyStack = [JSON.stringify(sections)];
    let historyIndex = 0;

    // DOM refs
    const appEl = document.getElementById('builder-app');
    const pageSwitcher = document.getElementById('builder-page-switcher');
    const saveStatusEl = document.getElementById('builder-save-status');
    const undoBtn = document.getElementById('builder-undo-btn');
    const redoBtn = document.getElementById('builder-redo-btn');
    const saveBtn = document.getElementById('builder-save-btn');
    const liveCheckbox = document.getElementById('builder-live-checkbox');
    const liveLabel = document.getElementById('builder-live-label');
    const viewLink = document.getElementById('builder-view-link');
    const frameShell = document.getElementById('builder-frame-shell');
    const iframe = document.getElementById('builder-preview-iframe');
    const outlineList = document.getElementById('builder-outline-list') || document.getElementById('builder-outline-list-locked');
    const inspectorEl = document.getElementById('builder-section-inspector');
    const toastEl = document.getElementById('builder-toast');
    const mobilePreviewBtn = document.getElementById('builder-mobile-preview-btn');

    // Modals
    const newPageBtn = document.getElementById('builder-new-page-btn');
    const newPageModal = document.getElementById('builder-new-page-modal');
    const mediaModal = document.getElementById('builder-media-modal');
    const mediaGrid = document.getElementById('builder-media-grid');
    const mediaFile = document.getElementById('builder-media-file');
    const mediaUploadBtn = document.getElementById('builder-media-upload-btn');

    function uid() {
        return 'sec_' + Math.random().toString(36).slice(2, 10);
    }

    function showToast(msg, isError = false) {
        toastEl.textContent = msg;
        toastEl.classList.toggle('is-error', isError);
        toastEl.hidden = false;
        clearTimeout(showToast._t);
        showToast._t = setTimeout(() => { toastEl.hidden = true; }, 3000);
    }

    function setDirty(dirty) {
        isDirty = dirty;
        saveStatusEl.textContent = dirty ? (i18n.unsaved || 'Unsaved changes') : (i18n.allSaved || 'All changes saved');
        saveStatusEl.classList.toggle('is-dirty', dirty);
    }

    function pushHistory() {
        const snap = JSON.stringify(sections);
        if (historyStack[historyIndex] === snap) return;
        historyStack.splice(historyIndex + 1);
        historyStack.push(snap);
        if (historyStack.length > 35) historyStack.shift();
        historyIndex = historyStack.length - 1;
        syncUndoRedo();
    }

    function syncUndoRedo() {
        undoBtn.disabled = historyIndex <= 0;
        redoBtn.disabled = historyIndex >= historyStack.length - 1;
    }

    // Tabs
    function switchTab(tabName) {
        document.querySelectorAll('.builder-tab-btn').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.tab === tabName);
        });
        ['add', 'section', 'page'].forEach((name) => {
            const p = document.getElementById('tab-panel-' + name);
            if (p) p.hidden = name !== tabName;
        });
    }

    document.querySelectorAll('.builder-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    // Page switcher
    if (pageSwitcher) {
        const currentPageSelectValue = pageSwitcher.value;
        pageSwitcher.addEventListener('change', () => {
            if (isDirty && !window.confirm(T('You have unsaved changes. Switch page anyway?'))) {
                pageSwitcher.value = currentPageSelectValue;
                return;
            }
            window.location.href = pageSwitcher.value;
        });
    }

    // Viewport switcher
    document.querySelectorAll('.builder-vp-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.builder-vp-btn').forEach((b) => b.classList.toggle('is-active', b === btn));
            frameShell.className = 'builder-frame-shell vp-' + btn.dataset.vp;
        });
    });

    const SVG_ICO = {
        edit: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>',
        eye: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
        image: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/></svg>',
        link: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
        trash: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
        copy: '<svg class="cms-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>',
    };

    // Mobile toggle sidebar <-> preview
    if (mobilePreviewBtn) {
        mobilePreviewBtn.addEventListener('click', () => {
            const showing = appEl.classList.toggle('mobile-show-preview');
            mobilePreviewBtn.innerHTML = showing ? (SVG_ICO.edit + ' ' + escHtml(T('Edit'))) : (SVG_ICO.eye + ' ' + escHtml(T('Preview')));
        });
    }

    // Modals close
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            btn.closest('.b-modal-backdrop').hidden = true;
        });
    });
    [newPageModal, mediaModal].forEach((m) => {
        if (!m) return;
        m.addEventListener('click', (e) => { if (e.target === m) m.hidden = true; });
    });
    if (newPageBtn && newPageModal) {
        newPageBtn.addEventListener('click', () => { newPageModal.hidden = false; });
    }

    // The server refuses a page above these limits, so stop before work is typed into it.
    function pageIsFull() {
        if (sections.length < cfg.maxSections) return false;
        showToast(i18n.tooManySections, true);
        return true;
    }

    // Add Section Catalog click
    document.querySelectorAll('[data-add-section]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (structureLocked || pageIsFull()) return;
            const type = btn.dataset.addSection;
            const def = catalog[type];
            if (!def) return;

            const fresh = {
                id: uid(),
                type: type,
                data: JSON.parse(JSON.stringify(def.defaults || {})),
            };
            const curIdx = sections.findIndex((s) => s.id === selectedId);
            if (curIdx >= 0) {
                sections.splice(curIdx + 1, 0, fresh);
            } else {
                sections.push(fresh);
            }
            selectedId = fresh.id;
            pushHistory();
            setDirty(true);
            renderOutline();
            renderInspector();
            switchTab('section');
            schedulePreview(true);
        });
    });

    // The starter blueprint whose sample items the next save adds.
    let starterBlueprint = cfg.starter || '';

    // Apply Blueprint
    document.querySelectorAll('[data-apply-blueprint]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (structureLocked) return;
            if (!window.confirm(i18n.confirmBlueprint || 'Replace current sections with this starter blueprint?')) return;
            try {
                const res = await send(routes.blueprint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ blueprint: btn.dataset.applyBlueprint }),
                });
                const data = await res.json();
                if (!res.ok || !data.sections) throw new Error(data.message || T('Failed'));
                sections = data.sections;
                selectedId = sections[0] ? sections[0].id : null;
                if (typeof data.hide_header === 'boolean') {
                    pageMeta.hide_header = data.hide_header;
                    const hh = document.getElementById('bp-hide-header');
                    if (hh) hh.checked = data.hide_header;
                }
                if (typeof data.hide_footer === 'boolean') {
                    pageMeta.hide_footer = data.hide_footer;
                    const hf = document.getElementById('bp-hide-footer');
                    if (hf) hf.checked = data.hide_footer;
                }
                pushHistory();
                setDirty(true);
                renderOutline();
                renderInspector();
                schedulePreview(true);
                starterBlueprint = btn.dataset.applyBlueprint;
                showToast(data.message);
            } catch (err) {
                showToast(err.message || T('Could not load blueprint.'), true);
            }
        });
    });

    // Undo / Redo
    undoBtn.addEventListener('click', () => {
        if (historyIndex <= 0) return;
        historyIndex--;
        sections = JSON.parse(historyStack[historyIndex]);
        if (!sections.some((s) => s.id === selectedId)) selectedId = sections[0] ? sections[0].id : null;
        syncUndoRedo();
        setDirty(true);
        renderOutline();
        renderInspector();
        schedulePreview(false);
    });

    redoBtn.addEventListener('click', () => {
        if (historyIndex >= historyStack.length - 1) return;
        historyIndex++;
        sections = JSON.parse(historyStack[historyIndex]);
        if (!sections.some((s) => s.id === selectedId)) selectedId = sections[0] ? sections[0].id : null;
        syncUndoRedo();
        setDirty(true);
        renderOutline();
        renderInspector();
        schedulePreview(false);
    });

    // Live / Draft toggle & Page Settings bindings
    if (liveCheckbox) {
        liveCheckbox.addEventListener('change', () => {
            pageMeta.status = liveCheckbox.checked ? 'published' : 'draft';
            if (liveLabel) liveLabel.textContent = liveCheckbox.checked ? (i18n.statusLive || 'Live') : (i18n.statusDraft || 'Draft');
            setDirty(true);
        });
    }

    function bindPageField(id, key, isBool = false, refreshPreview = false) {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener(isBool ? 'change' : 'input', () => {
            pageMeta[key] = isBool ? el.checked : el.value;
            setDirty(true);
            if (refreshPreview) schedulePreview(false);
        });
    }
    bindPageField('bp-title', 'title');
    bindPageField('bp-slug', 'slug');
    bindPageField('bp-show-nav', 'show_in_nav', true);
    bindPageField('bp-nav-order', 'nav_order');
    bindPageField('bp-meta-title', 'meta_title');
    bindPageField('bp-meta-desc', 'meta_description');
    bindPageField('bp-hide-header', 'hide_header', true, true);
    bindPageField('bp-hide-footer', 'hide_footer', true, true);

    // Left open longer than the session: get a new form token and send once more. Still refused means
    // signed out, and the work stays on this page until the user has signed in again.
    async function send(url, options) {
        const post = () => fetch(url, { ...options, headers: { ...options.headers, 'X-CSRF-TOKEN': cfg.csrf } });
        let res = await post();
        if (res.status === 419) {
            const fresh = await fetch(routes.token, { headers: { 'Accept': 'application/json' } });
            if (fresh.ok) {
                cfg.csrf = (await fresh.json()).token;
                res = await post();
            }
        }
        if (res.status === 401 || res.status === 419) throw new Error(i18n.signedOut);
        return res;
    }

    // Save Page via PUT JSON
    saveBtn.addEventListener('click', () => savePage());

    function copyInto(target, source) {
        Object.keys(target).forEach((key) => { if (!(key in source)) delete target[key]; });
        if (Array.isArray(target)) target.length = source.length;
        Object.keys(source).forEach((key) => {
            const old = target[key];
            const fresh = source[key];
            const bothFilled = old && fresh && typeof old === 'object' && typeof fresh === 'object';
            if (bothFilled && Array.isArray(old) === Array.isArray(fresh)) {
                copyInto(old, fresh);
            } else {
                target[key] = fresh;
            }
        });
    }

    async function savePage() {
        // An emptied title used to be saved as "Page"; ask for one instead of renaming the page.
        if (!String(pageMeta.title || '').trim()) {
            showToast(T('Give the page a title before saving.'), true);
            return;
        }
        saveBtn.disabled = true;
        saveStatusEl.textContent = i18n.saving || 'Saving...';
        const pageState = () => JSON.stringify([pageMeta, sections]);
        const sentState = pageState();
        const sentBlueprint = starterBlueprint;

        try {
            const res = await send(routes.save, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    title: String(pageMeta.title).trim(),
                    slug: pageMeta.slug || '',
                    status: pageMeta.status || 'published',
                    show_in_nav: Boolean(pageMeta.show_in_nav),
                    hide_header: Boolean(pageMeta.hide_header),
                    hide_footer: Boolean(pageMeta.hide_footer),
                    nav_order: parseInt(pageMeta.nav_order, 10) || 0,
                    meta_title: pageMeta.meta_title || '',
                    meta_description: pageMeta.meta_description || '',
                    sections: sections,
                    blueprint: sentBlueprint,
                    edit_version: cfg.editVersion || '',
                }),
            });
            const data = await res.json();
            if (res.status === 409 && data.edit_version) {
                setDirty(true);
                // Someone else saved this page in the meantime: replace theirs only on a clear yes.
                if (window.confirm(data.message)) {
                    cfg.editVersion = data.edit_version;
                    await savePage();
                }
                return;
            }
            if (!res.ok || !data.ok) {
                throw new Error(data.message || T('Save failed'));
            }
            cfg.editVersion = data.edit_version;
            // A draft gets no sample items yet: they are added by the first save as Live.
            if (sentBlueprint && starterBlueprint === sentBlueprint && data.page.status === 'published') {
                starterBlueprint = '';
                // Reloading must not bring sample items back once the owner has deleted them.
                window.history.replaceState(null, '', window.location.pathname);
            }
            // Typed while the save was on its way: keep it, and it still needs saving.
            const editedMeanwhile = pageState() !== sentState;
            const cleaned = Array.isArray(data.sections) && JSON.stringify(data.sections) !== JSON.stringify(sections);
            if (!editedMeanwhile && cleaned) {
                // The open fields and the picture window write into these same objects, so fill them
                // with the cleaned text instead of replacing them.
                copyInto(sections, data.sections);
                renderOutline();
                if (mediaModal.hidden && !inspectorEl.contains(document.activeElement)) renderInspector();
            }
            if (data.public_url && viewLink) {
                viewLink.href = data.public_url;
            }
            setDirty(editedMeanwhile);
            showToast(data.message || i18n.savedToast || T('Saved!'));
            schedulePreview(false);
        } catch (err) {
            setDirty(true);
            showToast(err.message || i18n.errorToast || T('Save failed'), true);
        } finally {
            saveBtn.disabled = false;
        }
    }

    // Live Preview Render
    function schedulePreview(scrollToSelected = false) {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => renderPreview(scrollToSelected), 220);
    }

    async function renderPreview(scrollToSelected = false) {
        try {
            const res = await send(routes.preview, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'text/html',
                    // The srcdoc preview inherits this page's CSP, so it must use this page's nonce.
                    'X-Cms-Csp-Nonce': cfg.cspNonce || '',
                },
                body: JSON.stringify({
                    sections: sections,
                    hide_header: Boolean(pageMeta.hide_header),
                    hide_footer: Boolean(pageMeta.hide_footer),
                }),
            });
            if (!res.ok) return;
            const html = await res.text();
            iframe.srcdoc = html;
            iframe.onload = () => {
                if (selectedId && iframe.contentWindow) {
                    iframe.contentWindow.postMessage({ type: 'mc-highlight-section', id: selectedId, scroll: scrollToSelected }, '*');
                }
            };
        } catch (err) {
            // Silent retry on next edit
        }
    }

    // Receive section clicks from preview iframe
    window.addEventListener('message', (e) => {
        // Only trust messages from our own preview iframe (srcdoc frames report a "null" origin).
        if (!iframe || e.source !== iframe.contentWindow) return;
        if (!e.data || e.data.type !== 'mc-select-section') return;
        selectedId = e.data.id;
        renderOutline();
        renderInspector();
        switchTab('section');
        appEl.classList.remove('mobile-show-preview');
        if (mobilePreviewBtn) mobilePreviewBtn.innerHTML = SVG_ICO.eye + ' ' + escHtml(T('Preview'));
    });

    // Outline ("On This Page") Renderer with Drag-and-Drop
    function renderOutline() {
        if (!outlineList) return;
        outlineList.innerHTML = '';

        sections.forEach((sec, idx) => {
            const def = catalog[sec.type] || { label: sec.type };
            const previewTitle = (sec.data && (sec.data.title || sec.data.name || sec.data.label || sec.data.eyebrow)) || '';
            const row = document.createElement('div');
            row.className = 'b-outline-item' + (sec.id === selectedId ? ' is-selected' : '');
            if (!structureLocked) row.draggable = true;

            const leftHtml =
                (!structureLocked ? '<span class="b-outline-drag" title="' + escHtml(T('Drag to reorder')) + '">⋮⋮</span>' : '') +
                '<span class="b-outline-label"></span>';
            row.innerHTML = leftHtml;
            const lblSpan = row.querySelector('.b-outline-label');
            lblSpan.textContent = def.label;
            if (previewTitle) {
                const sub = document.createElement('span');
                sub.className = 'b-outline-sub';
                sub.textContent = '· ' + String(previewTitle).slice(0, 22);
                lblSpan.appendChild(sub);
            }

            if (!structureLocked) {
                const acts = document.createElement('div');
                acts.className = 'b-outline-actions';
                acts.innerHTML =
                    '<button type="button" data-up title="' + escHtml(T('Move Up')) + '">↑</button>' +
                    '<button type="button" data-down title="' + escHtml(T('Move Down')) + '">↓</button>' +
                    '<button type="button" data-del title="' + escHtml(T('Delete')) + '">&times;</button>';
                acts.querySelector('[data-up]').addEventListener('click', (ev) => { ev.stopPropagation(); moveSection(idx, -1); });
                acts.querySelector('[data-down]').addEventListener('click', (ev) => { ev.stopPropagation(); moveSection(idx, 1); });
                acts.querySelector('[data-del]').addEventListener('click', (ev) => { ev.stopPropagation(); deleteSection(idx); });
                row.appendChild(acts);

                row.addEventListener('dragstart', () => { dragFromIndex = idx; row.classList.add('is-dragging'); });
                row.addEventListener('dragend', () => { dragFromIndex = null; row.classList.remove('is-dragging'); });
                row.addEventListener('dragover', (ev) => { ev.preventDefault(); });
                row.addEventListener('drop', (ev) => {
                    ev.preventDefault();
                    if (dragFromIndex === null || dragFromIndex === idx) return;
                    const [moved] = sections.splice(dragFromIndex, 1);
                    sections.splice(idx, 0, moved);
                    pushHistory();
                    setDirty(true);
                    renderOutline();
                    schedulePreview(false);
                });
            }

            row.addEventListener('click', () => {
                selectedId = sec.id;
                renderOutline();
                renderInspector();
                switchTab('section');
                if (iframe.contentWindow) {
                    iframe.contentWindow.postMessage({ type: 'mc-highlight-section', id: sec.id, scroll: true }, '*');
                }
            });

            outlineList.appendChild(row);
        });
    }

    function moveSection(idx, delta) {
        if (structureLocked) return;
        const target = idx + delta;
        if (target < 0 || target >= sections.length) return;
        const [moved] = sections.splice(idx, 1);
        sections.splice(target, 0, moved);
        pushHistory();
        setDirty(true);
        renderOutline();
        schedulePreview(false);
    }

    function duplicateSection(idx) {
        if (structureLocked || pageIsFull()) return;
        const copy = JSON.parse(JSON.stringify(sections[idx]));
        copy.id = uid();
        sections.splice(idx + 1, 0, copy);
        selectedId = copy.id;
        pushHistory();
        setDirty(true);
        renderOutline();
        renderInspector();
        schedulePreview(true);
    }

    function deleteSection(idx) {
        if (structureLocked) return;
        if (!window.confirm(i18n.confirmDeleteSection || 'Delete this section?')) return;
        const removed = sections.splice(idx, 1)[0];
        if (removed && removed.id === selectedId) {
            selectedId = sections[Math.max(0, idx - 1)] ? sections[Math.max(0, idx - 1)].id : null;
        }
        pushHistory();
        setDirty(true);
        renderOutline();
        renderInspector();
        schedulePreview(false);
    }

    // Media Picker Modal
    function openMediaPicker(onSelect) {
        mediaCallback = onSelect;
        mediaModal.hidden = false;
        loadMediaGrid();
    }

    // The library comes 60 images at a time, newest first; "Load more" adds the next 60.
    let mediaPage = 1;
    let mediaMoreBtn = null;
    async function loadMediaGrid(page = 1) {
        if (!mediaMoreBtn) {
            mediaMoreBtn = document.createElement('button');
            mediaMoreBtn.type = 'button';
            mediaMoreBtn.className = 'b-btn';
            mediaMoreBtn.style.margin = '12px auto 0';
            mediaMoreBtn.style.display = 'block';
            mediaMoreBtn.textContent = T('Load more');
            mediaMoreBtn.addEventListener('click', () => loadMediaGrid(mediaPage + 1));
            mediaGrid.after(mediaMoreBtn);
        }
        mediaMoreBtn.hidden = true;
        if (page === 1) {
            mediaGrid.innerHTML = '<p style="color:#78716c;">' + escHtml(T('Loading media...')) + '</p>';
        }
        try {
            const url = new URL(routes.mediaList, window.location.href);
            url.searchParams.set('page', String(page));
            const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const items = data.items || [];
            mediaPage = page;
            mediaMoreBtn.hidden = !data.has_more;
            if (items.length === 0 && page === 1) {
                mediaGrid.innerHTML = '<p style="color:#78716c;">' + escHtml(T('No images yet. Upload one above!')) + '</p>';
                return;
            }
            if (page === 1) mediaGrid.innerHTML = '';
            items.forEach((it) => {
                const card = document.createElement('div');
                card.className = 'b-media-card';
                card.innerHTML = '<img alt=""><button type="button">' + escHtml(T('Use Image')) + '</button>';
                card.querySelector('img').src = it.url;
                card.querySelector('button').addEventListener('click', () => {
                    if (mediaCallback) mediaCallback(it.url);
                    mediaModal.hidden = true;
                });
                mediaGrid.appendChild(card);
            });
        } catch (err) {
            if (page === 1) {
                mediaGrid.innerHTML = '<p style="color:#dc2626;">' + escHtml(T('Could not load media library.')) + '</p>';
            } else {
                mediaMoreBtn.hidden = false;
            }
        }
    }

    if (mediaUploadBtn) {
        mediaUploadBtn.addEventListener('click', async () => {
            const file = mediaFile && mediaFile.files && mediaFile.files[0];
            if (!file) return;
            mediaUploadBtn.disabled = true;
            const fd = new FormData();
            fd.append('image', file);
            try {
                const res = await send(routes.mediaUpload, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok || !data.media) throw new Error(data.message || T('Upload failed'));
                mediaFile.value = '';
                if (mediaCallback) mediaCallback(data.media.url);
                mediaModal.hidden = true;
                showToast(T('Image uploaded!'));
            } catch (err) {
                showToast(err.message || T('Upload failed'), true);
            } finally {
                mediaUploadBtn.disabled = false;
            }
        });
    }

    // Inspector UI Field Builders
    function addTextField(container, label, value, onChange, placeholder = '') {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML = '<label></label><input type="text" class="b-input">';
        wrap.querySelector('label').textContent = T(label);
        const input = wrap.querySelector('input');
        input.value = value || '';
        input.placeholder = T(placeholder);
        input.addEventListener('input', () => {
            onChange(input.value);
            setDirty(true);
            renderOutline();
            schedulePreview(false);
        });
        input.addEventListener('blur', pushHistory);
        container.appendChild(wrap);
    }

    function addUrlField(container, label, value, onChange, placeholder = '/page, #contact or https://...') {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML = '<label></label><input type="text" class="b-input">';
        wrap.querySelector('label').textContent = T(label);
        const input = wrap.querySelector('input');
        input.value = value || '';
        input.placeholder = T(placeholder);
        input.addEventListener('input', () => {
            onChange(input.value);
            setDirty(true);
            schedulePreview(false);
        });
        input.addEventListener('blur', pushHistory);

        if (linkTargets.length > 0) {
            const sel = document.createElement('select');
            sel.className = 'b-select';
            sel.style.marginTop = '5px';
            sel.style.fontSize = '12px';
            sel.setAttribute('aria-label', i18n.pickLink || 'Pick a Page or Section');

            const blank = document.createElement('option');
            blank.value = '';
            blank.textContent = i18n.pickLink || 'Pick a Page or Section...';
            sel.appendChild(blank);

            linkTargets.forEach((t) => {
                const opt = document.createElement('option');
                opt.value = t.url;
                opt.textContent = t.label;
                if (String(value || '') === String(t.url)) opt.selected = true;
                sel.appendChild(opt);
            });

            sel.addEventListener('change', () => {
                if (!sel.value) return;
                input.value = sel.value;
                onChange(sel.value);
                pushHistory();
                setDirty(true);
                schedulePreview(false);
            });
            wrap.appendChild(sel);
        }

        container.appendChild(wrap);
    }

    function addSelectField(container, label, value, options, onChange) {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML = '<label></label><select class="b-select"></select>';
        wrap.querySelector('label').textContent = T(label);
        const sel = wrap.querySelector('select');
        options.forEach(([val, text]) => {
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = T(text);
            if (String(value) === String(val)) opt.selected = true;
            sel.appendChild(opt);
        });
        sel.addEventListener('change', () => {
            onChange(sel.value);
            pushHistory();
            setDirty(true);
            schedulePreview(false);
        });
        container.appendChild(wrap);
    }

    function addCheckboxField(container, label, checked, onChange) {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML = '<label style="display:flex;align-items:center;gap:7px;cursor:pointer;"><input type="checkbox"><span></span></label>';
        const cb = wrap.querySelector('input');
        cb.checked = Boolean(checked);
        wrap.querySelector('span').textContent = T(label);
        cb.addEventListener('change', () => {
            onChange(cb.checked);
            pushHistory();
            setDirty(true);
            schedulePreview(false);
        });
        container.appendChild(wrap);
    }

    function resolveAssetUrl(url) {
        if (!url) return '';
        const s = String(url).trim();
        if (/^https?:\/\//i.test(s) || s.startsWith('data:')) return s;
        if (!s.startsWith('/') || s.startsWith('//')) return s;
        // Same rules as Cms::resolvePublicUrl: old /themes/ paths, and a path that already carries
        // the site folder (with or without /public) is not given the folder twice.
        let path = s.startsWith('/themes/') ? '/theme-assets/' + s.slice(8) : s;
        const base = String(cfg.basePath || '').replace(/\/+$/, '');
        if (!base) return path;
        const site = base.replace(/\/public$/, '');
        for (const b of [site + '/public', base, site].filter(Boolean).sort((a, c) => c.length - a.length)) {
            if (path.startsWith(b + '/')) { path = path.slice(b.length); break; }
        }
        return base + path;
    }

    function addImageField(container, label, value, onChange) {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML =
            '<label></label>' +
            '<div class="b-img-preview" ' + (value ? '' : 'hidden') + '><img alt=""></div>' +
            '<div style="display:flex;gap:6px;">' +
                '<button type="button" class="b-btn b-btn-sm" data-pick style="flex:1;">' + SVG_ICO.image + ' ' + escHtml(T('Choose / Upload')) + '</button>' +
                '<button type="button" class="b-btn b-btn-sm b-btn-danger" data-clear ' + (value ? '' : 'hidden') + '>&times;</button>' +
            '</div>';
        wrap.querySelector('label').textContent = T(label);
        const preview = wrap.querySelector('.b-img-preview');
        const img = preview.querySelector('img');
        const clearBtn = wrap.querySelector('[data-clear]');
        if (value) img.src = resolveAssetUrl(value);

        wrap.querySelector('[data-pick]').addEventListener('click', () => {
            openMediaPicker((url) => {
                img.src = resolveAssetUrl(url);
                preview.hidden = false;
                clearBtn.hidden = false;
                onChange(url);
                pushHistory();
                setDirty(true);
                schedulePreview(false);
            });
        });
        clearBtn.addEventListener('click', () => {
            img.src = '';
            preview.hidden = true;
            clearBtn.hidden = true;
            onChange('');
            pushHistory();
            setDirty(true);
            schedulePreview(false);
        });
        container.appendChild(wrap);
    }

    function addRichTextField(container, label, value, onChange) {
        const wrap = document.createElement('div');
        wrap.className = 'b-field';
        wrap.innerHTML =
            '<label></label>' +
            '<div class="b-rt-wrap">' +
                '<div class="b-rt-bar">' +
                    '<button type="button" data-cmd="bold" title="' + escHtml(T('Bold')) + '">B</button>' +
                    '<button type="button" data-cmd="italic" title="' + escHtml(T('Italic')) + '"><em>I</em></button>' +
                    '<button type="button" data-cmd="underline" title="' + escHtml(T('Underline')) + '"><u>U</u></button>' +
                    '<button type="button" data-cmd="formatBlock" data-val="h2" title="' + escHtml(T('Heading 2')) + '">H2</button>' +
                    '<button type="button" data-cmd="formatBlock" data-val="h3" title="' + escHtml(T('Heading 3')) + '">H3</button>' +
                    '<button type="button" data-cmd="formatBlock" data-val="p" title="' + escHtml(T('Paragraph')) + '">P</button>' +
                    '<button type="button" data-cmd="insertUnorderedList" title="' + escHtml(T('Bullets')) + '">&bull;</button>' +
                    '<button type="button" data-cmd="insertOrderedList" title="' + escHtml(T('Numbers')) + '">1.</button>' +
                    '<button type="button" data-cmd="align" data-val="left" title="' + escHtml(T('Align Left')) + '">L</button>' +
                    '<button type="button" data-cmd="align" data-val="center" title="' + escHtml(T('Align Center')) + '">C</button>' +
                    '<button type="button" data-cmd="align" data-val="right" title="' + escHtml(T('Align Right')) + '">R</button>' +
                    '<button type="button" data-cmd="createLink" title="' + escHtml(T('Link')) + '">' + SVG_ICO.link + '</button>' +
                    '<button type="button" data-cmd="insertImage" title="' + escHtml(T('Insert Image')) + '">' + SVG_ICO.image + '</button>' +
                '</div>' +
                '<div class="b-rt-editor" contenteditable="true" spellcheck="true"></div>' +
            '</div>';
        wrap.querySelector('label').textContent = T(label);
        const editor = wrap.querySelector('.b-rt-editor');
        editor.innerHTML = value || '<p></p>';

        function sync() {
            onChange(editor.innerHTML);
            setDirty(true);
            schedulePreview(false);
        }

        const photoTools = window.MudahPhotoTools(editor, T, () => {
            sync();
            pushHistory();
        });
        editor.before(photoTools.bar);

        editor.addEventListener('focus', () => {
            try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}
        });
        editor.addEventListener('input', sync);
        editor.addEventListener('blur', pushHistory);

        wrap.querySelector('.b-rt-bar').addEventListener('mousedown', (e) => {
            const btn = e.target.closest('button[data-cmd]');
            if (!btn) return;
            e.preventDefault();
            editor.focus();
            const cmd = btn.dataset.cmd;
            const val = btn.dataset.val || null;

            if (cmd === 'createLink') {
                const url = window.prompt(T('Enter URL (https://... or /page):'), 'https://');
                if (url) document.execCommand('createLink', false, url);
            } else if (cmd === 'insertImage') {
                openMediaPicker((url) => {
                    editor.focus();
                    const p = document.createElement('p');
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = '';
                    p.appendChild(img);
                    editor.appendChild(p);
                    sync();
                    pushHistory();
                    photoTools.select(img);
                });
                return;
            } else if (cmd === 'align' && val) {
                const sel = window.getSelection();
                let node = sel && sel.rangeCount > 0 ? sel.anchorNode : null;
                let block = null;
                while (node && node !== editor) {
                    if (node.nodeType === 1 && /^(P|H2|H3|H4|LI|DIV|BLOCKQUOTE)$/.test(node.tagName)) {
                        block = node;
                        break;
                    }
                    node = node.parentNode;
                }
                if (block) block.style.textAlign = val;
                else editor.style.textAlign = val;
            } else if (cmd === 'formatBlock' && val) {
                document.execCommand('formatBlock', false, '<' + val + '>');
            } else {
                document.execCommand(cmd, false, val);
            }
            sync();
        });

        container.appendChild(wrap);
    }

    // Section Inspector Renderer
    function renderInspector() {
        inspectorEl.innerHTML = '';
        const idx = sections.findIndex((s) => s.id === selectedId);
        if (idx === -1) {
            inspectorEl.innerHTML = '<p style="color:#78716c;font-size:13px;">' + (i18n.selectSectionHint || 'Click any section on the preview to edit it.') + '</p>';
            return;
        }

        const sec = sections[idx];
        const d = sec.data;
        const def = catalog[sec.type] || { label: sec.type };

        // Section Header
        const head = document.createElement('div');
        head.className = 'b-sec-header';
        head.innerHTML = '<strong></strong><div style="display:flex;gap:4px;"></div>';
        head.querySelector('strong').textContent = def.label;
        const btnBox = head.querySelector('div');
        if (!structureLocked) {
            const up = document.createElement('button'); up.type = 'button'; up.className = 'b-btn b-btn-sm'; up.textContent = '↑'; up.title = T('Move Up');
            const dn = document.createElement('button'); dn.type = 'button'; dn.className = 'b-btn b-btn-sm'; dn.textContent = '↓'; dn.title = T('Move Down');
            const dup = document.createElement('button'); dup.type = 'button'; dup.className = 'b-btn b-btn-sm'; dup.innerHTML = SVG_ICO.copy; dup.title = T('Duplicate');
            const del = document.createElement('button'); del.type = 'button'; del.className = 'b-btn b-btn-sm b-btn-danger'; del.innerHTML = SVG_ICO.trash; del.title = T('Delete');
            // The section may have moved since this panel was drawn, so look up where it is now.
            const onClick = (btn, action) => btn.addEventListener('click', () => {
                const at = sections.findIndex((s) => s.id === sec.id);
                if (at !== -1) action(at);
            });
            onClick(up, (at) => moveSection(at, -1));
            onClick(dn, (at) => moveSection(at, 1));
            onClick(dup, duplicateSection);
            onClick(del, deleteSection);
            btnBox.append(up, dn, dup, del);
        }
        inspectorEl.appendChild(head);

        // Type-Specific Content Controls
        switch (sec.type) {
            case 'hero':
                addTextField(inspectorEl, 'Eyebrow Badge', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Headline', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Intro Text', d.body, (v) => { d.body = v; });
                addImageField(inspectorEl, 'Hero Image', d.image, (v) => { d.image = v; });
                addTextField(inspectorEl, 'Primary Button Label', d.button_label, (v) => { d.button_label = v; });
                addUrlField(inspectorEl, 'Primary Button URL', d.button_url, (v) => { d.button_url = v; }, '#contact, /page or https://...');
                addTextField(inspectorEl, 'Secondary Button Label', d.secondary_label, (v) => { d.secondary_label = v; });
                addUrlField(inspectorEl, 'Secondary Button URL', d.secondary_url, (v) => { d.secondary_url = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Hero Layout', d.layout, [['split', 'Split (Text + Image)'], ['centered', 'Centered Stack'], ['compact', 'Compact (No Image)']], (v) => { d.layout = v; });
                }
                break;

            case 'profile':
                addImageField(inspectorEl, 'Avatar Photo', d.avatar, (v) => { d.avatar = v; });
                addTextField(inspectorEl, 'Name / Brand', d.name, (v) => { d.name = v; });
                addTextField(inspectorEl, 'Badge / Role', d.badge, (v) => { d.badge = v; });
                addRichTextField(inspectorEl, 'Bio', d.bio, (v) => { d.bio = v; });
                break;

            case 'image_text':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Heading', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Content', d.body, (v) => { d.body = v; });
                addImageField(inspectorEl, 'Image', d.image, (v) => { d.image = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Image Position', d.image_position, [['left', 'Image on Left'], ['right', 'Image on Right']], (v) => { d.image_position = v; });
                }
                addTextField(inspectorEl, 'Button Label (Optional)', d.button_label, (v) => { d.button_label = v; });
                addUrlField(inspectorEl, 'Button URL', d.button_url, (v) => { d.button_url = v; });
                break;

            case 'columns':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Section Title', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Columns', d.cols, [['2', '2 Columns'], ['3', '3 Columns'], ['4', '4 Columns']], (v) => { d.cols = parseInt(v, 10); });
                }
                renderRepeater(inspectorEl, 'Column Cards', d.items || (d.items = []), () => ({ icon: '04', title: T('New Feature'), text: '<p>' + escHtml(T('Describe this benefit.')) + '</p>' }), (card, item) => {
                    addTextField(card, 'Icon / Number', item.icon, (v) => { item.icon = v; });
                    addTextField(card, 'Title', item.title, (v) => { item.title = v; });
                    addRichTextField(card, 'Description', item.text, (v) => { item.text = v; });
                });
                break;

            case 'pricing':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Section Title', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                renderRepeater(inspectorEl, 'Pricing Plans', d.items || (d.items = []), () => ({ name: T('New Plan'), price: 'RM 149', badge: '', features: '<ul><li>' + escHtml(T('Feature 1')) + '</li><li>' + escHtml(T('Feature 2')) + '</li></ul>', button_label: T('Choose Plan'), button_url: '#contact', featured: false }), (card, item) => {
                    addTextField(card, 'Plan Name', item.name, (v) => { item.name = v; });
                    addTextField(card, 'Price', item.price, (v) => { item.price = v; });
                    addTextField(card, 'Badge (Optional)', item.badge, (v) => { item.badge = v; });
                    addRichTextField(card, 'Features List', item.features, (v) => { item.features = v; });
                    addTextField(card, 'Button Label', item.button_label, (v) => { item.button_label = v; });
                    addUrlField(card, 'Button URL', item.button_url, (v) => { item.button_url = v; });
                    addCheckboxField(card, 'Highlight as Featured', item.featured, (v) => { item.featured = v; });
                });
                break;

            case 'steps':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Section Title', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                renderRepeater(inspectorEl, 'Steps', d.items || (d.items = []), () => ({ title: T('Next Step'), text: '<p>' + escHtml(T('Explain what happens here.')) + '</p>' }), (card, item) => {
                    addTextField(card, 'Step Title', item.title, (v) => { item.title = v; });
                    addRichTextField(card, 'Description', item.text, (v) => { item.text = v; });
                });
                break;

            case 'cta':
                addTextField(inspectorEl, 'Heading', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Description', d.body, (v) => { d.body = v; });
                addTextField(inspectorEl, 'Button Label', d.button_label, (v) => { d.button_label = v; });
                addUrlField(inspectorEl, 'Button URL', d.button_url, (v) => { d.button_url = v; }, '#contact, #whatsapp or /page');
                break;

            case 'numbers':
                addTextField(inspectorEl, 'Heading (Optional)', d.title, (v) => { d.title = v; });
                renderRepeater(inspectorEl, 'Figures', d.items || (d.items = []), () => ({ value: '100+', label: T('Projects') }), (card, item) => {
                    addTextField(card, 'Value', item.value, (v) => { item.value = v; });
                    addTextField(card, 'Label', item.label, (v) => { item.label = v; });
                });
                break;

            case 'divider':
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Divider Style', d.style, [['line', 'Clean Line'], ['dots', 'Three Dots • • •'], ['space', 'Blank Space']], (v) => { d.style = v; });
                }
                break;

            case 'heading':
                addTextField(inspectorEl, 'Eyebrow (Optional)', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Title', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle (Optional)', d.subtitle, (v) => { d.subtitle = v; });
                break;

            case 'richtext':
                addTextField(inspectorEl, 'Heading (Optional)', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Formatted Content', d.body, (v) => { d.body = v; });
                break;

            case 'quote':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Section Title', d.title, (v) => { d.title = v; });
                renderRepeater(inspectorEl, 'Testimonials', d.items || (d.items = []), () => ({ quote: T('Great experience!'), author: T('Customer Name'), role: 'Kuala Lumpur' }), (card, item) => {
                    addTextField(card, 'Quote', item.quote, (v) => { item.quote = v; });
                    addTextField(card, 'Author', item.author, (v) => { item.author = v; });
                    addTextField(card, 'Location / Role', item.role, (v) => { item.role = v; });
                });
                break;

            case 'faq':
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Section Title', d.title, (v) => { d.title = v; });
                renderRepeater(inspectorEl, 'Questions', d.items || (d.items = []), () => ({ question: T('New Question?'), answer: '<p>' + escHtml(T('Your answer here.')) + '</p>' }), (card, item) => {
                    addTextField(card, 'Question', item.question, (v) => { item.question = v; });
                    addRichTextField(card, 'Answer', item.answer, (v) => { item.answer = v; });
                });
                break;

            case 'image':
                addImageField(inspectorEl, 'Image', d.image, (v) => { d.image = v; });
                addTextField(inspectorEl, 'Caption (Optional)', d.caption, (v) => { d.caption = v; });
                addUrlField(inspectorEl, 'Click Link URL (Optional)', d.link_url, (v) => { d.link_url = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Image Width', d.size, [['narrow', 'Narrow'], ['wide', 'Container Wide'], ['full', 'Full Bleed']], (v) => { d.size = v; });
                }
                break;

            case 'gallery':
                if (routes.gallery) {
                    const linkBox = document.createElement('div');
                    linkBox.style.marginBottom = '12px';
                    linkBox.innerHTML = '<a href="' + routes.gallery + '" target="_blank" rel="noopener" class="b-btn b-btn-sm" style="width:100%;">' + escHtml(T('Manage Gallery Photos')) + ' &rarr;</a>';
                    inspectorEl.appendChild(linkBox);
                }
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Title', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Photo Source', d.source, [['sqlite', 'Gallery / Portfolio Module (Auto)'], ['custom', 'Custom Selected Photos']], (v) => { d.source = v; renderInspector(); });
                    addCheckboxField(inspectorEl, 'Show Category Filter Buttons', d.show_filters, (v) => { d.show_filters = v; });
                }
                if (d.source === 'custom') {
                    renderRepeater(inspectorEl, 'Custom Photos', d.items || (d.items = []), () => ({ image: '', title: T('Photo Title'), category: T('General'), caption: '' }), (card, item) => {
                        addImageField(card, 'Photo', item.image, (v) => { item.image = v; });
                        addTextField(card, 'Title', item.title, (v) => { item.title = v; });
                        addTextField(card, 'Category', item.category, (v) => { item.category = v; });
                    });
                }
                break;

            case 'video':
                addTextField(inspectorEl, 'Heading (Optional)', d.title, (v) => { d.title = v; });
                addTextField(inspectorEl, 'YouTube or Vimeo URL', d.video_url, (v) => { d.video_url = v; }, 'https://www.youtube.com/watch?v=...');
                addTextField(inspectorEl, 'Caption (Optional)', d.caption, (v) => { d.caption = v; });
                break;

            case 'button':
                addTextField(inspectorEl, 'Button Label', d.label, (v) => { d.label = v; });
                addUrlField(inspectorEl, 'Destination URL', d.url, (v) => { d.url = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Button Style', d.style, [['primary', 'Solid Accent'], ['outline', 'Outline']], (v) => { d.style = v; });
                }
                break;

            case 'link_list':
                if (routes.bioLinks) {
                    const linkBox = document.createElement('div');
                    linkBox.style.marginBottom = '12px';
                    linkBox.innerHTML = '<a href="' + routes.bioLinks + '" target="_blank" rel="noopener" class="b-btn b-btn-sm" style="width:100%;">' + escHtml(T('Manage Bio Links')) + ' &rarr;</a>';
                    inspectorEl.appendChild(linkBox);
                }
                addTextField(inspectorEl, 'Heading (Optional)', d.title, (v) => { d.title = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Links Source', d.source, [['sqlite', 'Bio Links Module (Auto + Click Tracking)'], ['custom', 'Custom Inline Links']], (v) => { d.source = v; renderInspector(); });
                }
                if (d.source === 'custom') {
                    renderRepeater(inspectorEl, 'Links', d.items || (d.items = []), () => ({ icon: 'link', title: T('New Link'), subtitle: '', url: 'https://', highlight: false }), (card, item) => {
                        addTextField(card, 'Icon Name (e.g. link, message, globe)', item.icon, (v) => { item.icon = v; });
                        addTextField(card, 'Title', item.title, (v) => { item.title = v; });
                        addTextField(card, 'Subtitle', item.subtitle, (v) => { item.subtitle = v; });
                        addUrlField(card, 'URL', item.url, (v) => { item.url = v; });
                        addCheckboxField(card, 'Highlight Accent', item.highlight, (v) => { item.highlight = v; });
                    });
                }
                break;

            case 'social_icons':
                addTextField(inspectorEl, 'Heading (Optional)', d.title, (v) => { d.title = v; });
                break;

            case 'contact_buttons':
            case 'contact_form':
                addTextField(inspectorEl, 'Eyebrow (Optional)', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Heading', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                break;

            case 'products':
                if (routes.products) {
                    const linkBox = document.createElement('div');
                    linkBox.style.marginBottom = '12px';
                    linkBox.innerHTML = '<a href="' + routes.products + '" target="_blank" rel="noopener" class="b-btn b-btn-sm" style="width:100%;">' + escHtml(T('Manage Shop Products')) + ' &rarr;</a>';
                    inspectorEl.appendChild(linkBox);
                }
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Heading', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                if (!structureLocked) {
                    addCheckboxField(inspectorEl, 'Show Category Filters', d.show_filters, (v) => { d.show_filters = v; });
                }
                break;

            case 'latest_news':
                if (routes.posts) {
                    const linkBox = document.createElement('div');
                    linkBox.style.marginBottom = '12px';
                    linkBox.innerHTML = '<a href="' + routes.posts + '" target="_blank" rel="noopener" class="b-btn b-btn-sm" style="width:100%;">' + escHtml(T('Manage News')) + ' &rarr;</a>';
                    inspectorEl.appendChild(linkBox);
                }
                addTextField(inspectorEl, 'Eyebrow', d.eyebrow, (v) => { d.eyebrow = v; });
                addTextField(inspectorEl, 'Heading', d.title, (v) => { d.title = v; });
                addRichTextField(inspectorEl, 'Subtitle', d.subtitle, (v) => { d.subtitle = v; });
                if (!structureLocked) {
                    addSelectField(inspectorEl, 'Number of Articles', String(d.limit || 3), [['3', '3 Articles'], ['6', '6 Articles'], ['9', '9 Articles']], (v) => { d.limit = parseInt(v, 10); });
                }
                break;
        }

        // Common Section Styling (Hidden when Client Structure Lock is enabled)
        if (!structureLocked) {
            const styleHead = document.createElement('div');
            styleHead.className = 'b-cat-heading';
            styleHead.textContent = T('Section Style');
            inspectorEl.appendChild(styleHead);

            addSelectField(inspectorEl, 'Background', d.bg, [
                ['default', 'Page Background'],
                ['tint', 'Subtle Tint'],
                ['accent', 'Brand Accent'],
                ['dark', 'Dark Slate'],
            ], (v) => { d.bg = v; });

            addSelectField(inspectorEl, 'Text Alignment', d.align, [
                ['left', 'Left'],
                ['center', 'Center'],
                ['right', 'Right'],
            ], (v) => { d.align = v; });

            addSelectField(inspectorEl, 'Vertical Spacing', d.padding, [
                ['compact', 'Compact'],
                ['normal', 'Normal'],
                ['spacious', 'Spacious'],
            ], (v) => { d.padding = v; });
        }
    }

    function renderRepeater(container, heading, list, createBlank, renderFields) {
        const title = document.createElement('div');
        title.className = 'b-cat-heading';
        title.textContent = T(heading);
        container.appendChild(title);

        list.forEach((item, i) => {
            const card = document.createElement('div');
            card.className = 'b-item-card';
            const head = document.createElement('div');
            head.className = 'b-item-head';
            head.innerHTML = '<span>#' + (i + 1) + '</span>';
            if (!structureLocked) {
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'b-btn b-btn-sm b-btn-danger';
                del.textContent = '×';
                del.addEventListener('click', () => {
                    list.splice(i, 1);
                    pushHistory();
                    setDirty(true);
                    renderInspector();
                    schedulePreview(false);
                });
                head.appendChild(del);
            }
            card.appendChild(head);
            renderFields(card, item);
            container.appendChild(card);
        });

        if (!structureLocked) {
            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'b-btn b-btn-sm';
            addBtn.style.width = '100%';
            addBtn.style.marginBottom = '12px';
            addBtn.textContent = '+ ' + T('Add Item');
            addBtn.addEventListener('click', () => {
                if (list.length >= cfg.maxItems) {
                    showToast(i18n.tooManyItems, true);
                    return;
                }
                list.push(createBlank());
                pushHistory();
                setDirty(true);
                renderInspector();
                schedulePreview(false);
            });
            container.appendChild(addBtn);
        }
    }

    // Warn before leaving with unsaved changes
    window.addEventListener('beforeunload', (e) => {
        if (isDirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Initial boot
    syncUndoRedo();
    renderOutline();
    renderInspector();
    renderPreview(false);
})();
