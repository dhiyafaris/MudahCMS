/**
 * CMS Visual Inline Editor (Click-to-Edit ala TeenyCMS)
 * Zero third-party dependencies — pure Vanilla JS + Fetch API.
 */
(function () {
    'use strict';

    const bar = document.getElementById('cms-inline-bar');
    if (!bar) return;

    const saveUrl = bar.dataset.saveUrl;
    const uploadUrl = bar.dataset.uploadUrl;
    const mediaUrl = bar.dataset.mediaUrl;
    const csrfToken = bar.dataset.csrf;
    const i18n = JSON.parse(bar.dataset.i18n || '{}');

    const toggleBtn = document.getElementById('cms-toggle-edit');
    const saveBtn = document.getElementById('cms-save-btn');
    const discardBtn = document.getElementById('cms-discard-btn');
    const unsavedBadge = document.getElementById('cms-unsaved-badge');
    const hintEl = document.getElementById('cms-inline-hint');
    const rtToolbar = document.getElementById('cms-richtext-toolbar');
    const toastEl = document.getElementById('cms-toast');

    // Image swap modal elements
    const imageModal = document.getElementById('cms-image-modal');
    const imageModalClose = document.getElementById('cms-image-modal-close');
    const fileInput = document.getElementById('cms-inline-file-input');
    const uploadBtn = document.getElementById('cms-inline-upload-btn');
    const uploadStatus = document.getElementById('cms-inline-upload-status');
    const mediaGrid = document.getElementById('cms-inline-media-grid');

    let editMode = false;
    let activeImageEl = null;
    let activeRichtextEl = null;
    let imageModalMode = 'swap';
    let savedRange = null;
    const originalState = new Map();
    const dirtyBlocks = new Map();

    const editableNodes = Array.from(document.querySelectorAll('[data-cms]'));

    function getNodeValue(el) {
        const type = el.dataset.cmsType || 'text';
        if (type === 'image') {
            return el.getAttribute('src') || '';
        }
        if (type === 'richtext') {
            return el.innerHTML.trim();
        }
        return el.innerText.trim();
    }

    function setNodeValue(el, value) {
        const type = el.dataset.cmsType || 'text';
        if (type === 'image') {
            el.setAttribute('src', value);
        } else if (type === 'richtext') {
            el.innerHTML = value;
        } else {
            el.innerText = value;
        }
    }

    // Snapshot initial content for Discard support
    editableNodes.forEach((el) => {
        originalState.set(el.dataset.cms, getNodeValue(el));
    });

    function showToast(message, isError = false) {
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', isError);
        toastEl.hidden = false;
        clearTimeout(showToast._timer);
        showToast._timer = setTimeout(() => {
            toastEl.hidden = true;
        }, 3200);
    }

    function syncDirtyUI() {
        const count = dirtyBlocks.size;
        const hasChanges = count > 0;
        saveBtn.hidden = !editMode || !hasChanges;
        discardBtn.hidden = !editMode || !hasChanges;
        unsavedBadge.hidden = !hasChanges;
        if (hasChanges) {
            unsavedBadge.textContent = (i18n.unsaved || ':count unsaved').replace(':count', String(count));
        }
    }

    function markBlockChanged(el) {
        const key = el.dataset.cms;
        const type = el.dataset.cmsType || 'text';
        const current = getNodeValue(el);
        const initial = originalState.get(key);

        if (current !== initial) {
            dirtyBlocks.set(key, {
                key,
                type,
                content: current,
                label: el.dataset.cmsLabel || key,
                page_group: el.dataset.cmsGroup || 'general',
                el,
            });
            el.classList.add('cms-is-dirty');
        } else {
            dirtyBlocks.delete(key);
            el.classList.remove('cms-is-dirty');
        }

        syncDirtyUI();
    }

    function positionRichtextToolbar(el) {
        const rect = el.getBoundingClientRect();
        rtToolbar.hidden = false;
        const tbWidth = Math.min(rtToolbar.offsetWidth || 460, window.innerWidth - 20);
        const tbHeight = rtToolbar.offsetHeight || 44;
        let top = rect.top - tbHeight - 10;
        if (top < 10) {
            top = Math.min(window.innerHeight - tbHeight - 80, rect.bottom + 10);
        }
        top = Math.max(10, top);
        const left = Math.max(10, Math.min(window.innerWidth - tbWidth - 10, rect.left));
        rtToolbar.style.top = top + 'px';
        rtToolbar.style.left = left + 'px';
    }

    function hideRichtextToolbar() {
        rtToolbar.hidden = true;
        activeRichtextEl = null;
    }

    function onTextPaste(e) {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, text);
    }

    function onTextKeydown(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            e.currentTarget.blur();
        }
    }

    function onNodeInput(e) {
        markBlockChanged(e.currentTarget);
    }

    function onRichtextFocus(e) {
        activeRichtextEl = e.currentTarget;
        try {
            document.execCommand('defaultParagraphSeparator', false, 'p');
        } catch (err) {}
        positionRichtextToolbar(activeRichtextEl);
    }

    function onImageClick(e) {
        if (!editMode) return;
        e.preventDefault();
        e.stopPropagation();
        activeImageEl = e.currentTarget;
        imageModalMode = 'swap';
        openImageModal();
    }

    function enableEditMode() {
        editMode = true;
        document.body.classList.add('cms-edit-active');
        toggleBtn.classList.add('is-on');
        toggleBtn.textContent = i18n.editOn || 'Edit Mode: ON';
        hintEl.hidden = false;

        editableNodes.forEach((el) => {
            const type = el.dataset.cmsType || 'text';
            if (type === 'image') {
                el.addEventListener('click', onImageClick);
            } else {
                el.setAttribute('contenteditable', 'true');
                el.setAttribute('spellcheck', 'true');
                el.addEventListener('input', onNodeInput);
                el.addEventListener('paste', onTextPaste);
                if (type === 'text') {
                    el.addEventListener('keydown', onTextKeydown);
                } else if (type === 'richtext') {
                    el.addEventListener('focus', onRichtextFocus);
                }
            }
        });

        syncDirtyUI();
    }

    function disableEditMode() {
        editMode = false;
        document.body.classList.remove('cms-edit-active');
        toggleBtn.classList.remove('is-on');
        toggleBtn.textContent = i18n.editOff || 'Edit Mode: OFF';
        hintEl.hidden = true;
        hideRichtextToolbar();

        editableNodes.forEach((el) => {
            const type = el.dataset.cmsType || 'text';
            if (type === 'image') {
                el.removeEventListener('click', onImageClick);
            } else {
                el.removeAttribute('contenteditable');
                el.removeEventListener('input', onNodeInput);
                el.removeEventListener('paste', onTextPaste);
                el.removeEventListener('keydown', onTextKeydown);
                el.removeEventListener('focus', onRichtextFocus);
            }
        });

        syncDirtyUI();
    }

    toggleBtn.addEventListener('click', () => {
        if (editMode) {
            disableEditMode();
        } else {
            enableEditMode();
        }
    });

    function saveSelectionRange() {
        const sel = window.getSelection();
        if (sel && sel.rangeCount > 0) {
            savedRange = sel.getRangeAt(0).cloneRange();
        } else {
            savedRange = null;
        }
    }

    function applyBlockTextAlign(alignVal) {
        if (!activeRichtextEl) return;
        const allowed = ['left', 'center', 'right', 'justify'];
        if (!allowed.includes(alignVal)) return;

        const sel = window.getSelection();
        let targetBlock = null;
        if (sel && sel.rangeCount > 0) {
            let node = sel.anchorNode;
            while (node && node !== activeRichtextEl) {
                if (node.nodeType === 1 && /^(P|H2|H3|H4|LI|BLOCKQUOTE|DIV)$/.test(node.tagName)) {
                    targetBlock = node;
                    break;
                }
                node = node.parentNode;
            }
        }

        if (targetBlock) {
            targetBlock.style.textAlign = alignVal;
        } else {
            // Wrap bare text in a paragraph or align direct block children
            const firstBlock = activeRichtextEl.querySelector('p, h2, h3, h4, div, blockquote');
            if (firstBlock) {
                firstBlock.style.textAlign = alignVal;
            } else {
                const p = document.createElement('p');
                p.style.textAlign = alignVal;
                p.innerHTML = activeRichtextEl.innerHTML;
                activeRichtextEl.innerHTML = '';
                activeRichtextEl.appendChild(p);
            }
        }
    }

    // RichText mini-toolbar commands
    rtToolbar.addEventListener('mousedown', (e) => {
        const btn = e.target.closest('button[data-cmd]');
        if (!btn) return;
        e.preventDefault();
        const cmd = btn.dataset.cmd;
        const val = btn.dataset.val || null;

        if (cmd === 'createLink') {
            const url = window.prompt('Enter URL (https://... or /page):', 'https://');
            if (url) {
                document.execCommand('createLink', false, url);
            }
        } else if (cmd === 'insertImage') {
            saveSelectionRange();
            imageModalMode = 'insert';
            openImageModal();
            return;
        } else if (cmd === 'align') {
            applyBlockTextAlign(val);
        } else if (cmd === 'formatBlock' && val) {
            document.execCommand('formatBlock', false, '<' + val + '>');
        } else {
            document.execCommand(cmd, false, val);
        }

        if (activeRichtextEl) {
            markBlockChanged(activeRichtextEl);
        }
    });

    document.addEventListener('click', (e) => {
        if (!rtToolbar.hidden && !rtToolbar.contains(e.target) && (!imageModal || !imageModal.contains(e.target)) && (!activeRichtextEl || !activeRichtextEl.contains(e.target))) {
            hideRichtextToolbar();
        }
    });

    // Discard unsaved edits
    discardBtn.addEventListener('click', () => {
        dirtyBlocks.forEach((entry, key) => {
            setNodeValue(entry.el, originalState.get(key) ?? '');
            entry.el.classList.remove('cms-is-dirty');
        });
        dirtyBlocks.clear();
        syncDirtyUI();
        showToast(i18n.discardedToast || 'Unsaved changes discarded.');
    });

    // Save changes via Fetch API
    saveBtn.addEventListener('click', async () => {
        if (dirtyBlocks.size === 0) return;

        saveBtn.disabled = true;
        saveBtn.textContent = i18n.saving || 'Saving...';

        const payload = {
            blocks: Array.from(dirtyBlocks.values()).map(({ key, type, content, label, page_group }) => ({
                key,
                type,
                content,
                label,
                page_group,
            })),
        };

        try {
            const response = await fetch(saveUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const data = await response.json();

            dirtyBlocks.forEach((entry, key) => {
                const persisted = data.saved && Object.prototype.hasOwnProperty.call(data.saved, key)
                    ? data.saved[key]
                    : entry.content;
                setNodeValue(entry.el, persisted);
                originalState.set(key, persisted);
                entry.el.classList.remove('cms-is-dirty');
            });

            dirtyBlocks.clear();
            syncDirtyUI();
            showToast(data.message || i18n.savedToast || 'Saved!');
        } catch (err) {
            showToast(i18n.errorToast || 'Failed to save changes.', true);
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = i18n.save || 'Save Changes';
        }
    });

    // Image Swap Modal Logic
    function openImageModal() {
        uploadStatus.textContent = '';
        fileInput.value = '';
        imageModal.hidden = false;
        switchModalTab('upload');
    }

    function closeImageModal() {
        imageModal.hidden = true;
        activeImageEl = null;
    }

    function switchModalTab(tabName) {
        imageModal.querySelectorAll('.cms-tab-btn').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.tab === tabName);
        });
        document.getElementById('cms-tab-upload').hidden = tabName !== 'upload';
        document.getElementById('cms-tab-library').hidden = tabName !== 'library';

        if (tabName === 'library') {
            loadMediaLibrary();
        }
    }

    imageModal.querySelectorAll('.cms-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchModalTab(btn.dataset.tab));
    });

    imageModalClose.addEventListener('click', closeImageModal);
    imageModal.addEventListener('click', (e) => {
        if (e.target === imageModal) closeImageModal();
    });

    async function loadMediaLibrary() {
        mediaGrid.innerHTML = '<p style="color:#64748b;">Loading...</p>';
        try {
            const res = await fetch(mediaUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const items = data.items || [];
            if (items.length === 0) {
                mediaGrid.innerHTML = '<p style="color:#64748b;">' + (i18n.emptyMedia || 'No images found.') + '</p>';
                return;
            }
            mediaGrid.innerHTML = '';
            items.forEach((item) => {
                const card = document.createElement('div');
                card.className = 'cms-media-card';
                card.innerHTML = `
                    <img src="${item.url}" alt="">
                    <div class="cms-media-card-meta">
                        <span class="cms-media-card-name" title="${item.original_name}">${item.original_name}</span>
                        <button type="button" class="cms-media-pick-btn">${i18n.useImage || 'Use Image'}</button>
                    </div>
                `;
                card.querySelector('.cms-media-pick-btn').addEventListener('click', () => {
                    applyImageSwap(item.url);
                });
                mediaGrid.appendChild(card);
            });
        } catch (err) {
            mediaGrid.innerHTML = '<p style="color:#dc2626;">Could not load media library.</p>';
        }
    }

    uploadBtn.addEventListener('click', async () => {
        const file = fileInput.files && fileInput.files[0];
        if (!file) {
            uploadStatus.textContent = 'Please select an image file first.';
            return;
        }

        uploadBtn.disabled = true;
        uploadStatus.textContent = i18n.uploading || 'Uploading...';

        const formData = new FormData();
        formData.append('image', file);

        try {
            const res = await fetch(uploadUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData,
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData.message || 'Upload failed');
            }

            const data = await res.json();
            if (data.media && data.media.url) {
                applyImageSwap(data.media.url);
            }
        } catch (err) {
            uploadStatus.textContent = err.message || 'Upload failed.';
        } finally {
            uploadBtn.disabled = false;
        }
    });

    function applyImageSwap(url) {
        if (imageModalMode === 'insert' && activeRichtextEl) {
            const img = document.createElement('img');
            img.src = url;
            img.alt = '';
            img.style.maxWidth = '100%';
            img.style.height = 'auto';

            activeRichtextEl.focus();
            if (savedRange && activeRichtextEl.contains(savedRange.commonAncestorContainer)) {
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(savedRange);
                savedRange.deleteContents();
                savedRange.insertNode(img);
                savedRange.setStartAfter(img);
                savedRange.collapse(true);
            } else {
                const p = document.createElement('p');
                p.appendChild(img);
                activeRichtextEl.appendChild(p);
            }

            markBlockChanged(activeRichtextEl);
            savedRange = null;
            imageModalMode = 'swap';
            closeImageModal();
            return;
        }

        if (!activeImageEl) return;
        activeImageEl.setAttribute('src', url);
        markBlockChanged(activeImageEl);
        closeImageModal();
    }

    // Warn before leaving page with unsaved visual edits
    window.addEventListener('beforeunload', (e) => {
        if (dirtyBlocks.size > 0) {
            e.preventDefault();
            e.returnValue = i18n.leaveWarning || '';
        }
    });

    // Auto-enable Edit Mode when opened via ?edit=1 from Admin Panel
    const params = new URLSearchParams(window.location.search);
    if (params.get('edit') === '1') {
        enableEditMode();
    }
})();
