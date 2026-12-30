/**
 * Size and position for photos in a text editor. Click a photo and a bar with the choices opens.
 * A choice is a class on the photo (cms-photo-small, cms-photo-center...), styled in photos.css.
 */
window.MudahPhotoTools = function (editor, T, onChange) {
    'use strict';

    const GROUPS = [
        ['Size', [['Small', 'cms-photo-small'], ['Medium', 'cms-photo-medium'], ['Full width', '']]],
        ['Position', [['Left', 'cms-photo-left'], ['Center', 'cms-photo-center'], ['Right', 'cms-photo-right']]],
    ];
    let photo = null;
    const buttons = [];

    const bar = document.createElement('div');
    bar.className = 'photo-tools';
    bar.hidden = true;
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', T('Photo'));

    const refresh = () => {
        bar.hidden = !(photo && editor.contains(photo));
        if (bar.hidden) return;
        buttons.forEach(({ button, name, names }) => {
            const on = name ? photo.classList.contains(name) : !names.some((n) => n && photo.classList.contains(n));
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    };

    GROUPS.forEach(([title, choices]) => {
        const group = document.createElement('div');
        group.className = 'photo-tools-group';
        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', T(title));
        const label = document.createElement('span');
        label.textContent = T(title);
        group.appendChild(label);
        const names = choices.map((choice) => choice[1]);
        choices.forEach(([text, name]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = T(text);
            button.addEventListener('click', () => {
                if (!photo) return;
                photo.classList.remove(...names.filter(Boolean));
                if (name) photo.classList.add(name);
                if (!photo.classList.length) photo.removeAttribute('class');
                refresh();
                onChange();
            });
            group.appendChild(button);
            buttons.push({ button, name, names });
        });
        bar.appendChild(group);
    });
    // Keeps the photo selected in the text while a button is clicked.
    bar.addEventListener('mousedown', (e) => e.preventDefault());

    const show = (img) => {
        const top = editor.getBoundingClientRect().top;
        photo = img;
        refresh();
        // In a long text the bar stays under the page header, and the photo stays where it was clicked.
        const header = document.querySelector('.admin-topbar');
        bar.style.top = (header ? header.offsetHeight : 0) + 'px';
        window.scrollBy({ top: editor.getBoundingClientRect().top - top, behavior: 'instant' });
    };
    const select = (img) => {
        const range = document.createRange();
        range.selectNode(img);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        show(img);
    };
    const selectedPhoto = () => {
        const selection = window.getSelection();
        if (!selection.rangeCount) return null;
        const range = selection.getRangeAt(0);
        const node = range.startContainer.childNodes[range.startOffset];
        return !range.collapsed && node && node.nodeName === 'IMG' && range.toString() === '' ? node : null;
    };

    editor.addEventListener('click', (e) => (e.target.nodeName === 'IMG' ? select(e.target) : show(null)));
    editor.addEventListener('keyup', () => show(selectedPhoto()));
    editor.addEventListener('input', refresh);

    return { bar, select, close: () => show(null) };
};
