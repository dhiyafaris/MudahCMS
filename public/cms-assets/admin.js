/**
 * CMS Admin Panel JavaScript (Zero Dependencies)
 * - Responsive mobile drawer
 * - Lightweight built-in WYSIWYG editor
 * - Reusable Media Library Picker & Upload Modal
 * - Copy URL helper
 * - Unsaved changes bar and leave-page warning (form[data-save-bar])
 * - Jump buttons on long pages ([data-jump-nav], [data-jump])
 */
(function () {
    'use strict';

    // Translated UI text from the admin layout, keyed by the English wording (English is the fallback).
    const uiText = (() => {
        const el = document.getElementById('admin-i18n-json');
        try { return el ? JSON.parse(el.textContent || '{}') : {}; } catch (e) { return {}; }
    })();
    const T = (text) => (Object.prototype.hasOwnProperty.call(uiText, text) ? uiText[text] : text);
    const escHtml = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    // Remember which form was sent last, so an error coming back is shown next to that form
    // (a page can have several password boxes: backup, restore, update, undo).
    const formKey = (form) => {
        const action = form.getAttribute('action') || '';
        const same = Array.from(document.querySelectorAll('form')).filter((f) => (f.getAttribute('action') || '') === action);
        return location.pathname + '|' + action + '|' + same.indexOf(form);
    };
    document.addEventListener('submit', (e) => {
        if (e.target instanceof HTMLFormElement) {
            try { sessionStorage.setItem('mc-last-form', formKey(e.target)); } catch (err) { /* storage off */ }
        }
    }, true);

    // Fields the server rejected: mark them for screen readers, show the message under the form
    // that was sent, and move focus to the first one.
    (() => {
        const el = document.getElementById('admin-error-fields');
        let errors = {};
        try { errors = el ? JSON.parse(el.textContent || '{}') : {}; } catch (e) { errors = {}; }
        if (Array.isArray(errors)) errors = Object.fromEntries(errors.map((n) => [n, '']));
        const names = Object.keys(errors);
        let lastKey = null;
        try { lastKey = sessionStorage.getItem('mc-last-form'); sessionStorage.removeItem('mc-last-form'); } catch (e) { lastKey = null; }
        if (names.length === 0) return;
        const sent = lastKey ? Array.from(document.querySelectorAll('form')).find((f) => formKey(f) === lastKey) : null;
        const scope = sent || document;
        let first = null;
        names.forEach((name) => {
            // "items.0.qty" arrives as a dotted name; form fields use items[0][qty].
            const parts = String(name).split('.');
            const field = parts[0] + parts.slice(1).map((p) => '[' + p + ']').join('');
            scope.querySelectorAll('[name="' + CSS.escape(field) + '"], [name="' + CSS.escape(field + '[]') + '"]').forEach((input) => {
                input.setAttribute('aria-invalid', 'true');
                if (input.type === 'hidden') return;
                if (!first) first = input;
            });
        });
        if (sent) {
            const note = document.createElement('p');
            note.className = 'admin-form-error';
            note.setAttribute('role', 'alert');
            note.textContent = names.map((n) => errors[n]).filter(Boolean).join(' ');
            if (note.textContent !== '') sent.appendChild(note);
            // To the message, not the middle of the form: Settings and Design are many screens long.
            (note.isConnected ? note : sent).scrollIntoView({ block: 'center' });
        }
        if (first && typeof first.focus === 'function') first.focus({ preventScroll: true });
    })();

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

    // 1b. Declarative helpers (no inline onclick=, which the Content Security Policy blocks)
    //   data-confirm="Message"           ask before a form submits or a button/link acts
    //   data-copy="text" / data-copy-from="#id"   copy to clipboard; data-copied-label shows after
    //   data-fill='{"#id": "value"}'     put values into fields
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form instanceof HTMLFormElement && form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('click', (e) => {
        const el = e.target instanceof Element ? e.target.closest('[data-confirm], [data-copy], [data-copy-from], [data-fill]') : null;
        if (!el || el.tagName === 'FORM') return;

        if (el.dataset.confirm && !window.confirm(el.dataset.confirm)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }

        if (el.dataset.copy !== undefined || el.dataset.copyFrom) {
            const source = el.dataset.copyFrom ? document.querySelector(el.dataset.copyFrom) : null;
            const text = source ? source.value : el.dataset.copy;
            if (navigator.clipboard && text !== undefined) {
                navigator.clipboard.writeText(text).then(() => {
                    if (el.dataset.copiedLabel) el.textContent = el.dataset.copiedLabel;
                });
            }
        }

        if (el.dataset.fill) {
            try {
                Object.entries(JSON.parse(el.dataset.fill)).forEach(([selector, value]) => {
                    const field = document.querySelector(selector);
                    if (field) field.value = value;
                });
            } catch (err) { /* malformed data-fill: ignore */ }
        }
    });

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

    const pickerSearch = document.getElementById('admin-picker-search');
    const pickerMore = document.getElementById('admin-picker-more');
    let pickerPage = 1;
    let pickerTerm = '';
    let pickerRequest = 0;

    // Page 1 replaces the grid; "Load more" appends the next 60. The search box filters by name.
    async function fetchPickerMedia(page = 1) {
        if (!modal || !pickerGrid) return;
        const useLabel = modal.dataset.useLabel || 'Use Image';
        const emptyLabel = modal.dataset.emptyLabel || 'No images uploaded yet.';
        const url = new URL(modal.dataset.listUrl, window.location.href);
        // Page 1 starts a new list for what is typed now; later pages continue that same list.
        if (page === 1) pickerTerm = pickerSearch ? pickerSearch.value.trim() : '';
        const request = ++pickerRequest;
        url.searchParams.set('page', String(page));
        if (pickerTerm !== '') url.searchParams.set('q', pickerTerm);

        if (page === 1) {
            pickerGrid.innerHTML = '<p style="color:#64748b;">' + escHtml(T('Loading...')) + '</p>';
        }
        if (pickerMore) pickerMore.disabled = true;

        try {
            const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (request !== pickerRequest) return; // a newer search or page has been asked for since
            const items = data.items || [];
            pickerPage = page;
            if (pickerMore) {
                pickerMore.hidden = !data.has_more;
                pickerMore.disabled = false;
            }

            if (items.length === 0 && page === 1) {
                const empty = document.createElement('p');
                empty.style.color = '#64748b';
                empty.textContent = emptyLabel;
                pickerGrid.replaceChildren(empty);
                return;
            }

            if (page === 1) pickerGrid.replaceChildren();
            items.forEach((item) => {
                // Build with DOM APIs: file names come from uploaders and must never be parsed as HTML.
                const card = document.createElement('div');
                card.className = 'picker-card';

                const img = document.createElement('img');
                img.src = item.url;
                img.alt = '';

                const foot = document.createElement('div');
                foot.className = 'picker-card-foot';

                const name = document.createElement('span');
                name.className = 'picker-card-name';
                name.title = item.original_name || '';
                name.textContent = item.original_name || '';

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-primary btn-sm';
                button.textContent = useLabel;

                foot.append(name, button);
                card.append(img, foot);
                button.addEventListener('click', () => {
                    if (mediaPickerCallback) mediaPickerCallback(item.url, item);
                    closeMediaPicker();
                });
                pickerGrid.appendChild(card);
            });
        } catch (err) {
            if (request !== pickerRequest) return;
            if (pickerMore) pickerMore.disabled = false;
            // A failed "Load more" keeps the images already shown; the button can be tried again.
            if (page === 1) {
                pickerGrid.innerHTML = '<p style="color:#b91c1c;">' + escHtml(T('Failed to load media library.')) + '</p>';
            }
        }
    }

    if (pickerMore) {
        pickerMore.addEventListener('click', () => {
            // Typed a new search that hasn't run yet: start it instead of adding to the old list.
            const typed = pickerSearch ? pickerSearch.value.trim() : '';
            fetchPickerMedia(typed === pickerTerm ? pickerPage + 1 : 1);
        });
    }
    if (pickerSearch) {
        let searchTimer = null;
        pickerSearch.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => fetchPickerMedia(1), 300);
        });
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
                    uploadStatus.textContent = T('Please select an image file first.');
                    return;
                }

                uploadBtn.disabled = true;
                uploadStatus.textContent = T('Uploading...');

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
                        throw new Error(err.message || T('Upload failed.'));
                    }

                    const data = await res.json();
                    if (data.media && data.media.url && mediaPickerCallback) {
                        mediaPickerCallback(data.media.url, data.media);
                        closeMediaPicker();
                    }
                } catch (err) {
                    uploadStatus.textContent = err.message || T('Upload failed.');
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
                    // Setting a value from code fires no event: tell listeners (the save bar) it changed.
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        }

        if (removeBtn && input) {
            removeBtn.addEventListener('click', () => {
                input.value = '';
                refreshPreview('');
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }
    });

    // 4. Full Pure-Vanilla WYSIWYG Text Editor ([data-wysiwyg])
    document.querySelectorAll('textarea[data-wysiwyg]').forEach((textarea) => {
        const wrap = document.createElement('div');
        wrap.className = 'wysiwyg-wrap';

        const toolbar = document.createElement('div');
        toolbar.className = 'wysiwyg-toolbar';
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', T('Text formatting'));

        const editor = document.createElement('div');
        editor.className = 'wysiwyg-editor';
        editor.contentEditable = 'true';
        editor.innerHTML = textarea.value || '';

        const sourceArea = document.createElement('textarea');
        sourceArea.className = 'wysiwyg-source';
        sourceArea.hidden = true;
        sourceArea.spellcheck = false;

        let isSourceMode = false;
        let savedRange = null;

        const saveSelection = () => {
            const sel = window.getSelection();
            if (sel && sel.rangeCount > 0 && editor.contains(sel.anchorNode)) {
                savedRange = sel.getRangeAt(0).cloneRange();
            }
        };

        const restoreSelection = () => {
            editor.focus();
            if (savedRange) {
                const sel = window.getSelection();
                if (sel) {
                    sel.removeAllRanges();
                    sel.addRange(savedRange);
                }
            }
        };

        const syncToTextarea = () => {
            textarea.value = isSourceMode ? sourceArea.value.trim() : editor.innerHTML.trim();
        };

        const exec = (cmd, val = null) => {
            if (isSourceMode) return;
            editor.focus();
            try { document.execCommand('styleWithCSS', false, true); } catch (_) {}
            document.execCommand(cmd, false, val);
            syncToTextarea();
        };

        const addSep = () => {
            const sep = document.createElement('span');
            sep.className = 'wysiwyg-sep';
            sep.setAttribute('aria-hidden', 'true');
            toolbar.appendChild(sep);
        };

        const addBtn = (html, title, onClick, extraClass = '') => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wysiwyg-btn' + (extraClass ? ' ' + extraClass : '');
            btn.title = T(title);
            btn.setAttribute('aria-label', T(title));
            btn.innerHTML = html;
            btn.addEventListener('mousedown', (e) => {
                e.preventDefault();
                saveSelection();
                onClick(btn);
            });
            toolbar.appendChild(btn);
            return btn;
        };

        // Block style selector
        const blockSelect = document.createElement('select');
        blockSelect.className = 'wysiwyg-select';
        blockSelect.setAttribute('aria-label', T('Text style'));
        [
            ['P', 'Paragraph'],
            ['H2', 'Heading 2'],
            ['H3', 'Heading 3'],
            ['H4', 'Heading 4'],
            ['BLOCKQUOTE', 'Quote'],
            ['PRE', 'Code Block'],
        ].forEach(([val, label]) => {
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = T(label);
            blockSelect.appendChild(opt);
        });
        blockSelect.addEventListener('change', () => {
            if (isSourceMode) return;
            exec('formatBlock', blockSelect.value);
            blockSelect.selectedIndex = 0;
        });
        toolbar.appendChild(blockSelect);
        addSep();

        // Inline formatting
        addBtn('<strong>B</strong>', 'Bold (Ctrl+B)', () => exec('bold'));
        addBtn('<em>I</em>', 'Italic (Ctrl+I)', () => exec('italic'));
        addBtn('<u>U</u>', 'Underline (Ctrl+U)', () => exec('underline'));
        addBtn('<s>S</s>', 'Strikethrough', () => exec('strikeThrough'));
        addBtn('<code style="font-size:12px;">&lt;/&gt;</code>', 'Inline Code', () => {
            if (isSourceMode) return;
            const sel = window.getSelection();
            const text = sel ? sel.toString() : '';
            if (text) {
                const escaped = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                exec('insertHTML', `<code>${escaped}</code>`);
            }
        });
        addBtn('Tx', 'Clear Formatting', () => {
            exec('removeFormat');
            exec('unlink');
        });
        addSep();

        // Text & Highlight Color pickers
        const createColorControl = (labelHtml, title, cmd, defaultColor) => {
            const holder = document.createElement('label');
            holder.className = 'wysiwyg-color-btn';
            holder.title = T(title);
            holder.innerHTML = `${labelHtml}<input type="color" value="${defaultColor}" aria-label="${escHtml(T(title))}">`;
            const colorInput = holder.querySelector('input');
            holder.addEventListener('mousedown', () => saveSelection());
            colorInput.addEventListener('input', () => {
                if (isSourceMode) return;
                restoreSelection();
                try { document.execCommand('styleWithCSS', false, true); } catch (_) {}
                document.execCommand(cmd, false, colorInput.value);
                syncToTextarea();
            });
            toolbar.appendChild(holder);
        };
        createColorControl('<span style="border-bottom:3px solid #dc2626;padding:0 2px;">A</span>', 'Text Color', 'foreColor', '#0f172a');
        createColorControl('<span style="background:#fef08a;padding:0 3px;border-radius:3px;">H</span>', 'Highlight Color', 'hiliteColor', '#fef08a');
        addSep();

        // Alignment
        const ico = (paths) => `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
        addBtn(ico('<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="15" y2="12"/><line x1="3" y1="18" x2="18" y2="18"/>'), 'Align Left', () => exec('justifyLeft'));
        addBtn(ico('<line x1="3" y1="6" x2="21" y2="6"/><line x1="6" y1="12" x2="18" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/>'), 'Align Center', () => exec('justifyCenter'));
        addBtn(ico('<line x1="3" y1="6" x2="21" y2="6"/><line x1="9" y1="12" x2="21" y2="12"/><line x1="6" y1="18" x2="21" y2="18"/>'), 'Align Right', () => exec('justifyRight'));
        addBtn(ico('<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>'), 'Justify', () => exec('justifyFull'));
        addSep();

        // Lists, Divider & Table
        addBtn(ico('<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>'), 'Bullet List', () => exec('insertUnorderedList'));
        addBtn(ico('<line x1="10" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="10" y1="18" x2="21" y2="18"/><path d="M4 6h1v4"/><path d="M4 10h2"/><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>'), 'Numbered List', () => exec('insertOrderedList'));
        addBtn('&mdash;', 'Horizontal Line', () => exec('insertHorizontalRule'));
        addBtn(escHtml(T('Table')), 'Insert Table', () => {
            if (isSourceMode) return;
            const dims = window.prompt(T('Table size (rows x columns, e.g. 3x3):'), '3x3');
            if (!dims) return;
            const m = dims.match(/(\d+)\s*[xX×, ]\s*(\d+)/);
            const rows = Math.max(1, Math.min(12, m ? parseInt(m[1], 10) : 3));
            const cols = Math.max(1, Math.min(8, m ? parseInt(m[2], 10) : 3));
            let html = '<table><thead><tr>';
            for (let c = 1; c <= cols; c++) html += `<th>${escHtml(T('Header'))} ${c}</th>`;
            html += '</tr></thead><tbody>';
            for (let r = 1; r <= rows; r++) {
                html += '<tr>';
                for (let c = 1; c <= cols; c++) html += '<td>' + escHtml(T('Cell')) + '</td>';
                html += '</tr>';
            }
            html += '</tbody></table><p><br></p>';
            restoreSelection();
            document.execCommand('insertHTML', false, html);
            syncToTextarea();
        });
        addSep();

        // Inline Link Bar (non-blocking alternative to window.prompt)
        const linkBar = document.createElement('div');
        linkBar.className = 'wysiwyg-subbar';
        linkBar.hidden = true;
        linkBar.innerHTML = `
            <input type="text" class="form-control wysiwyg-link-url" placeholder="${escHtml(T('https://example.com or /about'))}" style="flex:1;min-width:180px;padding:6px 10px;font-size:14px;">
            <label style="display:inline-flex;align-items:center;gap:5px;font-size:13px;font-weight:600;white-space:nowrap;">
                <input type="checkbox" class="wysiwyg-link-blank"> ${escHtml(T('New tab'))}
            </label>
            <button type="button" class="btn btn-primary btn-sm wysiwyg-link-apply">${escHtml(T('Apply'))}</button>
            <button type="button" class="btn btn-secondary btn-sm wysiwyg-link-remove">${escHtml(T('Unlink'))}</button>
            <button type="button" class="btn btn-secondary btn-sm wysiwyg-link-cancel">&times;</button>
        `;
        const linkUrlInput = linkBar.querySelector('.wysiwyg-link-url');
        const linkBlankInput = linkBar.querySelector('.wysiwyg-link-blank');

        linkBar.querySelector('.wysiwyg-link-apply').addEventListener('click', () => {
            const url = (linkUrlInput.value || '').trim();
            if (url && !/^\s*javascript:/i.test(url)) {
                restoreSelection();
                const sel = window.getSelection();
                const hasText = sel && sel.toString().trim() !== '';
                const safeUrl = url.replace(/"/g, '&quot;');
                const targetAttr = linkBlankInput.checked ? ' target="_blank" rel="noopener noreferrer"' : '';
                if (hasText) {
                    const safeLabel = sel.toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    document.execCommand('insertHTML', false, `<a href="${safeUrl}"${targetAttr}>${safeLabel}</a>`);
                } else {
                    document.execCommand('insertHTML', false, `<a href="${safeUrl}"${targetAttr}>${safeUrl}</a>`);
                }
                syncToTextarea();
            }
            linkBar.hidden = true;
        });
        linkBar.querySelector('.wysiwyg-link-remove').addEventListener('click', () => {
            restoreSelection();
            document.execCommand('unlink', false, null);
            syncToTextarea();
            linkBar.hidden = true;
        });
        linkBar.querySelector('.wysiwyg-link-cancel').addEventListener('click', () => {
            linkBar.hidden = true;
        });

        addBtn(escHtml(T('Link')), 'Insert / Edit Link', () => {
            if (isSourceMode) return;
            linkBar.hidden = !linkBar.hidden;
            if (!linkBar.hidden) {
                linkUrlInput.value = 'https://';
                linkBlankInput.checked = false;
                linkUrlInput.focus();
                linkUrlInput.select();
            }
        });

        const photoTools = window.MudahPhotoTools(editor, T, syncToTextarea);
        addBtn(escHtml(T('Image')), 'Insert Image from Media Library', () => {
            if (isSourceMode) return;
            openMediaPicker((url, item) => {
                restoreSelection();
                const alt = (item && item.alt_text) ? item.alt_text.replace(/"/g, '&quot;') : '';
                const before = Array.from(editor.querySelectorAll('img'));
                document.execCommand('insertHTML', false, `<p><img src="${url}" alt="${alt}"></p>`);
                syncToTextarea();
                const added = Array.from(editor.querySelectorAll('img')).find((img) => !before.includes(img));
                if (added) photoTools.select(added);
            });
        });

        addBtn(escHtml(T('Shortcode')), 'Insert Add-on Shortcode', () => {
            if (isSourceMode) return;
            const slug = window.prompt(T('Enter Add-on slug (e.g. contact-form):'), 'contact-form');
            if (!slug) return;
            const clean = slug.trim().replace(/[^a-zA-Z0-9_-]/g, '');
            if (!clean) return;
            restoreSelection();
            document.execCommand('insertHTML', false, `<p>[addon:${clean}]</p>`);
            syncToTextarea();
        });
        addSep();

        // Undo / Redo & HTML Source Toggle
        addBtn(ico('<polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>'), 'Undo', () => exec('undo'));
        addBtn(ico('<polyline points="15 14 20 9 15 4"/><path d="M4 20v-7a4 4 0 0 1 4-4h12"/>'), 'Redo', () => exec('redo'));

        const sourceBtn = addBtn('&lt;&gt; HTML', 'Toggle HTML Source View', () => {
            isSourceMode = !isSourceMode;
            if (isSourceMode) {
                sourceArea.value = editor.innerHTML.trim();
                editor.hidden = true;
                linkBar.hidden = true;
                photoTools.close();
                sourceArea.hidden = false;
                sourceBtn.classList.add('is-active');
                sourceArea.focus();
            } else {
                editor.innerHTML = sourceArea.value;
                sourceArea.hidden = true;
                editor.hidden = false;
                sourceBtn.classList.remove('is-active');
                editor.focus();
            }
            syncToTextarea();
        }, 'wysiwyg-source-btn');

        editor.addEventListener('input', syncToTextarea);
        editor.addEventListener('keyup', saveSelection);
        editor.addEventListener('mouseup', saveSelection);
        sourceArea.addEventListener('input', syncToTextarea);

        textarea.hidden = true;
        textarea.parentNode.insertBefore(wrap, textarea);
        wrap.appendChild(toolbar);
        wrap.appendChild(linkBar);
        wrap.appendChild(photoTools.bar);
        wrap.appendChild(editor);
        wrap.appendChild(sourceArea);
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
            const copiedText = btn.dataset.copiedText || T('Copied!');
            const origText = btn.textContent;
            try {
                await navigator.clipboard.writeText(url);
                btn.textContent = copiedText;
                setTimeout(() => { btn.textContent = origText; }, 1800);
            } catch (err) {
                window.prompt(T('Copy URL:'), url);
            }
        });
    });

    // 6. Unsaved changes: <form data-save-bar> shows a bar at the bottom of the screen once
    // anything in it changes, and the browser asks before leaving the page with changes unsaved.
    const watched = document.querySelector('form[data-save-bar]');
    if (watched) {
        const mainButton = Array.from(watched.elements).find((el) => el.type === 'submit' && !el.name);
        // Password boxes count only once typed or pasted into: the browser fills saved passwords in
        // without telling the page until the first click, which is no change of the owner's.
        const typedPasswords = new Set();
        ['keydown', 'paste', 'cut'].forEach((type) => watched.addEventListener(type, (e) => {
            if (e.target.type === 'password') typedPasswords.add(e.target);
        }, true));
        // Everything the form would send, in page order, so edits, added or removed rows and
        // reordering all count. The security token and buttons are left out.
        const snapshot = () => Array.from(watched.elements).map((el) => {
            if (!el.name || el.name === '_token' || el.disabled || ['submit', 'button', 'reset'].includes(el.type)) return '';
            if (el.type === 'password') return typedPasswords.has(el) && el.value !== '' ? el.name + '=' + el.value : '';
            if (el.type === 'checkbox' || el.type === 'radio') return el.name + '=' + (el.checked ? el.value : '');
            if (el.type === 'file') return el.name + '=' + Array.from(el.files || []).map((f) => f.name + ':' + f.size).join(',');
            if (el.type === 'select-multiple') return el.name + '=' + Array.from(el.selectedOptions).map((o) => o.value).join(',');
            return el.name + '=' + el.value;
        }).filter(Boolean).join('\n');

        let saved = snapshot();
        // A save the server turned back still holds unsaved changes (its fields were marked above).
        const cameBackWithErrors = Array.from(watched.elements).some((el) => el.getAttribute('aria-invalid') === 'true');
        let leaving = false;
        let sentAt = 0;
        // Tells a save that worked from one that didn't: the page after a save that worked shows a
        // success message, and marks this visit to the form as saved (see below).
        const visit = String(Date.now()) + Math.random();
        const stored = (key, value) => {
            try {
                if (value !== undefined) sessionStorage.setItem(key, value);
                return sessionStorage.getItem(key);
            } catch (err) { return null; }
        };
        const sent = stored('mc-form-sent');
        if (sent) {
            if (document.querySelector('.alert-success')) stored('mc-form-saved', sent);
            stored('mc-form-sent', '');
        }

        const bar = document.createElement('div');
        bar.className = 'admin-save-bar';
        bar.hidden = true;
        bar.setAttribute('role', 'region');
        bar.setAttribute('aria-label', T('You have unsaved changes.'));
        bar.innerHTML = '<p class="admin-save-bar-text" aria-live="polite"></p>'
            + '<div class="admin-save-bar-actions">'
            + '<button type="button" class="btn btn-secondary" data-save-bar-discard>' + escHtml(T('Discard')) + '</button>'
            + '<button type="button" class="btn btn-primary" data-save-bar-save>' + escHtml(mainButton ? mainButton.textContent.trim() : T('Save Changes')) + '</button>'
            + '</div>';
        document.body.appendChild(bar);
        const barText = bar.querySelector('.admin-save-bar-text');

        const isDirty = () => cameBackWithErrors || snapshot() !== saved;
        // A button in the form saved some of its fields by itself (connecting Telegram): those count as
        // saved now, unsaved changes to the other fields still don't.
        watched.addEventListener('mudah:saved-part', (e) => {
            const others = (text) => text.split('\n').filter((line) => !e.detail.names.some((name) => line.startsWith(name + '='))).join('\n');
            const otherChanges = others(snapshot()) !== others(saved);
            e.detail.apply();
            if (!otherChanges) saved = snapshot();
            refresh();
        });
        let queued = false;
        const refresh = () => {
            if (queued) return;
            queued = true;
            // Wait a moment: some widgets (image picker, add/remove row buttons) change the form
            // right after the click or keystroke that we hear about.
            setTimeout(() => {
                queued = false;
                const dirty = isDirty();
                if (dirty === !bar.hidden) return;
                bar.hidden = !dirty;
                barText.textContent = dirty ? T('You have unsaved changes.') : '';
                document.body.classList.toggle('has-save-bar', dirty);
            }, 60);
        };
        ['input', 'change', 'click'].forEach((type) => document.addEventListener(type, refresh, true));
        new MutationObserver(refresh).observe(watched, { childList: true, subtree: true });
        refresh();

        const barButtons = bar.querySelectorAll('button');
        bar.querySelector('[data-save-bar-save]').addEventListener('click', () => {
            if (leaving) return;
            if (typeof watched.requestSubmit === 'function') watched.requestSubmit(mainButton || undefined);
            else if (mainButton) mainButton.click();
            else watched.submit();
        });
        bar.querySelector('[data-save-bar-discard]').addEventListener('click', () => {
            if (!window.confirm(T('Discard your changes? This cannot be undone.'))) return;
            leaving = true;
            // Load the page fresh (not a reload, which some browsers fill back in with the typed values).
            location.replace(location.href.split('#')[0]);
        });

        // Saving leaves the page on purpose. A form whose own confirm box was cancelled
        // never reaches this listener, so the warning stays on for it. The bar's buttons are
        // switched off, and a second click on the form's own button is ignored for a while, so the
        // form is not sent twice (which could create two records).
        watched.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            if (Date.now() - sentAt < 15000) {
                e.preventDefault();
                return;
            }
            sentAt = Date.now();
            leaving = true;
            stored('mc-form-sent', visit);
            barButtons.forEach((b) => { b.disabled = true; });
        });
        // Another form on the page (send a test email, apply a preset, restore a version) also
        // leaves it: ask in our own words instead of the browser's general "Leave site?" box.
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (form === watched || e.defaultPrevented || leaving || form.target === '_blank' || !isDirty()) return;
            if (window.confirm(T('You have unsaved changes. Leave this page anyway?'))) {
                leaving = true;
            } else {
                e.preventDefault();
            }
        });
        window.addEventListener('beforeunload', (e) => {
            if (leaving || !isDirty()) return;
            e.preventDefault();
            e.returnValue = '';
        });
        // Coming back with the Back button shows this page as it was before it was left, which may
        // be before a save: load it fresh so the form shows what is really saved. Text that was
        // never saved (the session ran out, the server gave an error) stays.
        window.addEventListener('pageshow', (e) => {
            if (!e.persisted) return;
            if (isDirty() && stored('mc-form-saved') !== visit) {
                leaving = false;
                sentAt = 0;
                barButtons.forEach((b) => { b.disabled = false; });
                refresh();
                return;
            }
            location.replace(location.href.split('#')[0]);
        });
    }

    // 7. Jump buttons on long pages: one for each section ([id][data-jump]) that is on show.
    const jumpNav = document.querySelector('[data-jump-nav]');
    if (jumpNav) {
        const topbar = document.querySelector('.admin-topbar');
        const menuRow = topbar.querySelector('.topbar-left');
        const jumps = Array.from(document.querySelectorAll('[id][data-jump]')).map((section) => {
            const link = document.createElement('a');
            link.href = '#' + section.id;
            link.textContent = section.dataset.jump;
            jumpNav.append(link);
            return { section, link };
        });
        let line = 0; // where a section starts, just under the two bars
        let picked = null; // the button just clicked, until the page is scrolled again
        let pickedAt = 0;
        let current = null;

        const mark = () => {
            if (picked && Math.abs(window.scrollY - pickedAt) > 2) picked = null;
            const shown = jumps.filter((jump) => !jump.link.hidden);
            let next = picked || shown[0];
            let nextTop = -Infinity;
            if (!picked) {
                shown.forEach((jump) => {
                    const top = jump.section.getBoundingClientRect().top;
                    // Of two sections side by side, the first one counts.
                    if (top <= line + 4 && top > nextTop + 2) { next = jump; nextTop = top; }
                });
                // The last section can be too short to ever reach the top.
                if (window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) next = shown[shown.length - 1];
            }
            if (!next || next === current) return;
            if (current) current.link.removeAttribute('aria-current');
            next.link.setAttribute('aria-current', 'true');
            current = next;
            // Keep the marked button in view in the swipe row, without moving the page.
            jumpNav.scrollLeft = next.link.offsetLeft - (jumpNav.clientWidth - next.link.offsetWidth) / 2;
        };

        const measure = () => {
            jumps.forEach(({ section, link }) => { link.hidden = section.getClientRects().length === 0; });
            jumpNav.hidden = jumps.filter(({ link }) => !link.hidden).length < 3;
            // On phones only the menu row stays at the top (admin.css).
            const top = getComputedStyle(topbar).display === 'contents' ? menuRow.offsetHeight : topbar.offsetHeight;
            jumpNav.style.setProperty('--jump-top', top + 'px');
            line = top + jumpNav.offsetHeight + 12;
            document.documentElement.style.scrollPaddingTop = line + 'px';
            mark();
        };

        const jumpTo = (jump) => {
            if (jump.section.tagName === 'DETAILS') jump.section.open = true;
            jump.section.scrollIntoView();
            picked = jump;
            pickedAt = window.scrollY;
            mark();
        };

        jumpNav.addEventListener('click', (e) => {
            const jump = jumps.find(({ link }) => link === e.target);
            if (!jump || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            // Replaced, not added: Back leaves the page instead of going through every jump.
            history.replaceState(history.state, '', jump.link.hash);
            jumpTo(jump);
            jump.section.tabIndex = -1;
            jump.section.focus({ preventScroll: true });
        });

        // Sections come and go (AI Studio's tabs) and bars change height with the screen.
        const sizes = new ResizeObserver(measure);
        [topbar, menuRow, document.querySelector('.admin-content')].forEach((el) => sizes.observe(el));
        window.addEventListener('scroll', () => requestAnimationFrame(mark), { passive: true });
        measure();
        // The browser went to a linked section before these buttons were there: go again.
        const visit = performance.getEntriesByType('navigation')[0];
        const linked = jumps.find(({ link }) => link.hash === location.hash);
        if (linked && visit && visit.type === 'navigate') jumpTo(linked);
    }
})();
