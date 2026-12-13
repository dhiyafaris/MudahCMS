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
                const empty = document.createElement('p');
                empty.style.color = '#64748b';
                empty.textContent = emptyLabel;
                pickerGrid.replaceChildren(empty);
                return;
            }

            pickerGrid.replaceChildren();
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

    // 4. Full Pure-Vanilla WYSIWYG Text Editor ([data-wysiwyg])
    document.querySelectorAll('textarea[data-wysiwyg]').forEach((textarea) => {
        const wrap = document.createElement('div');
        wrap.className = 'wysiwyg-wrap';

        const toolbar = document.createElement('div');
        toolbar.className = 'wysiwyg-toolbar';
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', 'Text formatting');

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
            btn.title = title;
            btn.setAttribute('aria-label', title);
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
        blockSelect.setAttribute('aria-label', 'Text style');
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
            opt.textContent = label;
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
            holder.title = title;
            holder.innerHTML = `${labelHtml}<input type="color" value="${defaultColor}" aria-label="${title}">`;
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
        addBtn('Table', 'Insert Table', () => {
            if (isSourceMode) return;
            const dims = window.prompt('Table size (rows x columns, e.g. 3x3):', '3x3');
            if (!dims) return;
            const m = dims.match(/(\d+)\s*[xX×, ]\s*(\d+)/);
            const rows = Math.max(1, Math.min(12, m ? parseInt(m[1], 10) : 3));
            const cols = Math.max(1, Math.min(8, m ? parseInt(m[2], 10) : 3));
            let html = '<table><thead><tr>';
            for (let c = 1; c <= cols; c++) html += `<th>Header ${c}</th>`;
            html += '</tr></thead><tbody>';
            for (let r = 1; r <= rows; r++) {
                html += '<tr>';
                for (let c = 1; c <= cols; c++) html += '<td>Cell</td>';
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
            <input type="text" class="form-control wysiwyg-link-url" placeholder="https://example.com or /about" style="flex:1;min-width:180px;padding:6px 10px;font-size:14px;">
            <label style="display:inline-flex;align-items:center;gap:5px;font-size:13px;font-weight:600;white-space:nowrap;">
                <input type="checkbox" class="wysiwyg-link-blank"> New tab
            </label>
            <button type="button" class="btn btn-primary btn-sm wysiwyg-link-apply">Apply</button>
            <button type="button" class="btn btn-secondary btn-sm wysiwyg-link-remove">Unlink</button>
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

        addBtn('Link', 'Insert / Edit Link', () => {
            if (isSourceMode) return;
            linkBar.hidden = !linkBar.hidden;
            if (!linkBar.hidden) {
                linkUrlInput.value = 'https://';
                linkBlankInput.checked = false;
                linkUrlInput.focus();
                linkUrlInput.select();
            }
        });

        addBtn('Image', 'Insert Image from Media Library', () => {
            if (isSourceMode) return;
            openMediaPicker((url, item) => {
                restoreSelection();
                const alt = (item && item.alt_text) ? item.alt_text.replace(/"/g, '&quot;') : '';
                document.execCommand('insertHTML', false, `<p><img src="${url}" alt="${alt}"></p>`);
                syncToTextarea();
            });
        });

        addBtn('Shortcode', 'Insert Add-on Shortcode', () => {
            if (isSourceMode) return;
            const slug = window.prompt('Enter Add-on slug (e.g. contact-form):', 'contact-form');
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
