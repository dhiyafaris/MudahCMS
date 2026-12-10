/**
 * CMS Admin Panel JavaScript (Zero Dependencies)
 * - Responsive mobile drawer
 * - Lightweight built-in WYSIWYG editor
 * - Reusable Media Library Picker & Upload Modal
 * - Copy URL helper
 */
(function () {
    'use strict';

    // 1. Mobile Sidebar Drawer
    const menuBtn = document.getElementById('admin-mobile-menu-btn');
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('admin-sidebar-backdrop');

    function closeSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.remove('is-open');
        backdrop.classList.remove('is-open');
    }

    if (menuBtn && sidebar && backdrop) {
        menuBtn.addEventListener('click', () => {
            sidebar.classList.toggle('is-open');
            backdrop.classList.toggle('is-open');
        });
        backdrop.addEventListener('click', closeSidebar);
    }

    // 2. Reusable Media Picker Modal
    const modal = document.getElementById('admin-media-modal');
    const modalClose = document.getElementById('admin-media-modal-close');
    const pickerGrid = document.getElementById('admin-picker-grid');
    const uploadInput = document.getElementById('admin-picker-file');
    const uploadBtn = document.getElementById('admin-picker-upload-btn');
    const uploadStatus = document.getElementById('admin-picker-upload-status');

    let mediaPickerCallback = null;

    function openMediaPicker(onSelect) {
        if (!modal) return;
        mediaPickerCallback = onSelect;
        if (uploadStatus) uploadStatus.textContent = '';
        if (uploadInput) uploadInput.value = '';
        modal.hidden = false;
        switchPickerTab('library');
    }

    function closeMediaPicker() {
        if (!modal) return;
        modal.hidden = true;
        mediaPickerCallback = null;
    }

    function switchPickerTab(tab) {
        if (!modal) return;
        modal.querySelectorAll('.admin-tab-btn').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.tab === tab);
        });
        const libPanel = document.getElementById('admin-picker-tab-library');
        const upPanel = document.getElementById('admin-picker-tab-upload');
        if (libPanel) libPanel.hidden = tab !== 'library';
        if (upPanel) upPanel.hidden = tab !== 'upload';

        if (tab === 'library') {
            fetchPickerMedia();
        }
    }

    async function fetchPickerMedia() {
        if (!modal || !pickerGrid) return;
        const listUrl = modal.dataset.listUrl;
        const useLabel = modal.dataset.useLabel || 'Use Image';
        const emptyLabel = modal.dataset.emptyLabel || 'No images uploaded yet.';

        pickerGrid.innerHTML = '<p style="color:#64748b;">Loading...</p>';

        try {
            const res = await fetch(listUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const items = data.items || [];

            if (items.length === 0) {
                pickerGrid.innerHTML = '<p style="color:#64748b;">' + emptyLabel + '</p>';
                return;
            }

            pickerGrid.innerHTML = '';
            items.forEach((item) => {
                const card = document.createElement('div');
                card.className = 'picker-card';
                card.innerHTML = `
                    <img src="${item.url}" alt="">
                    <div class="picker-card-foot">
                        <span class="picker-card-name" title="${item.original_name}">${item.original_name}</span>
                        <button type="button" class="btn btn-primary btn-sm">${useLabel}</button>
                    </div>
                `;
                card.querySelector('button').addEventListener('click', () => {
                    if (mediaPickerCallback) mediaPickerCallback(item.url, item);
                    closeMediaPicker();
                });
                pickerGrid.appendChild(card);
            });
        } catch (err) {
            pickerGrid.innerHTML = '<p style="color:#b91c1c;">Failed to load media library.</p>';
        }
    }

    if (modal) {
        modal.querySelectorAll('.admin-tab-btn').forEach((btn) => {
            btn.addEventListener('click', () => switchPickerTab(btn.dataset.tab));
        });

        if (modalClose) modalClose.addEventListener('click', closeMediaPicker);
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeMediaPicker();
        });

        if (uploadBtn && uploadInput) {
            uploadBtn.addEventListener('click', async () => {
                const file = uploadInput.files && uploadInput.files[0];
                if (!file) {
                    uploadStatus.textContent = 'Please select an image file first.';
                    return;
                }

                uploadBtn.disabled = true;
                uploadStatus.textContent = 'Uploading...';

                const formData = new FormData();
                formData.append('image', file);

                try {
                    const res = await fetch(modal.dataset.uploadUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': modal.dataset.csrf,
                        },
                        body: formData,
                    });

                    if (!res.ok) {
                        const err = await res.json().catch(() => ({}));
                        throw new Error(err.message || 'Upload failed.');
                    }

                    const data = await res.json();
                    if (data.media && data.media.url && mediaPickerCallback) {
                        mediaPickerCallback(data.media.url, data.media);
                        closeMediaPicker();
                    }
                } catch (err) {
                    uploadStatus.textContent = err.message || 'Upload failed.';
                } finally {
                    uploadBtn.disabled = false;
                }
            });
        }
    }

    // 3. Bind Image Field Pickers ([data-image-picker])
    document.querySelectorAll('[data-image-picker]').forEach((wrapper) => {
        const input = wrapper.querySelector('input[type="hidden"], input[type="text"]');
        const previewBox = wrapper.querySelector('[data-image-preview]');
        const previewImg = wrapper.querySelector('[data-image-preview] img');
        const chooseBtn = wrapper.querySelector('[data-choose-image]');
        const removeBtn = wrapper.querySelector('[data-remove-image]');

        function refreshPreview(url) {
            if (!previewBox || !previewImg) return;
            if (url) {
                previewImg.src = url;
                previewBox.hidden = false;
                if (removeBtn) removeBtn.hidden = false;
            } else {
                previewImg.src = '';
                previewBox.hidden = true;
                if (removeBtn) removeBtn.hidden = true;
            }
        }

        if (chooseBtn && input) {
            chooseBtn.addEventListener('click', () => {
                openMediaPicker((url) => {
                    input.value = url;
                    refreshPreview(url);
                });
            });
        }

        if (removeBtn && input) {
            removeBtn.addEventListener('click', () => {
                input.value = '';
                refreshPreview('');
            });
        }
    });

    // 4. Lightweight Built-in WYSIWYG Editor ([data-wysiwyg])
    document.querySelectorAll('textarea[data-wysiwyg]').forEach((textarea) => {
        const wrap = document.createElement('div');
        wrap.className = 'wysiwyg-wrap';

        const toolbar = document.createElement('div');
        toolbar.className = 'wysiwyg-toolbar';

        const buttons = [
            { label: 'Bold', cmd: 'bold' },
            { label: 'Italic', cmd: 'italic' },
            { label: 'Heading 2', cmd: 'formatBlock', val: 'H2' },
            { label: 'Heading 3', cmd: 'formatBlock', val: 'H3' },
            { label: 'Paragraph', cmd: 'formatBlock', val: 'P' },
            { label: 'Bullet List', cmd: 'insertUnorderedList' },
            { label: 'Numbered List', cmd: 'insertOrderedList' },
            { label: 'Quote', cmd: 'formatBlock', val: 'BLOCKQUOTE' },
            { label: 'Link', cmd: 'createLink' },
            { label: 'Insert Image', cmd: 'insertImage' },
        ];

        const editor = document.createElement('div');
        editor.className = 'wysiwyg-editor';
        editor.contentEditable = 'true';
        editor.innerHTML = textarea.value || '';

        const syncToTextarea = () => {
            textarea.value = editor.innerHTML.trim();
        };

        buttons.forEach((b) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wysiwyg-btn';
            btn.textContent = b.label;
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                editor.focus();
                if (b.cmd === 'createLink') {
                    const url = window.prompt('Enter link URL (https://... or /page):', 'https://');
                    if (url) document.execCommand('createLink', false, url);
                    syncToTextarea();
                } else if (b.cmd === 'insertImage') {
                    // Save caret selection before opening modal
                    const sel = window.getSelection();
                    const savedRange = sel && sel.rangeCount > 0 ? sel.getRangeAt(0).cloneRange() : null;
                    openMediaPicker((url, item) => {
                        editor.focus();
                        if (savedRange && sel) {
                            sel.removeAllRanges();
                            sel.addRange(savedRange);
                        }
                        const alt = (item && item.alt_text) ? item.alt_text.replace(/"/g, '&quot;') : '';
                        document.execCommand('insertHTML', false, `<p><img src="${url}" alt="${alt}"></p>`);
                        syncToTextarea();
                    });
                } else {
                    document.execCommand(b.cmd, false, b.val || null);
                    syncToTextarea();
                }
            });
            toolbar.appendChild(btn);
        });

        editor.addEventListener('input', syncToTextarea);

        textarea.hidden = true;
        textarea.parentNode.insertBefore(wrap, textarea);
        wrap.appendChild(toolbar);
        wrap.appendChild(editor);
        wrap.appendChild(textarea);

        const form = textarea.closest('form');
        if (form) {
            form.addEventListener('submit', syncToTextarea);
        }
    });

    // 5. Copy URL Buttons
    document.querySelectorAll('[data-copy-url]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.dataset.copyUrl;
            const copiedText = btn.dataset.copiedText || 'Copied!';
            const origText = btn.textContent;
            try {
                await navigator.clipboard.writeText(url);
                btn.textContent = copiedText;
                setTimeout(() => { btn.textContent = origText; }, 1800);
            } catch (err) {
                window.prompt('Copy URL:', url);
            }
        });
    });
})();
