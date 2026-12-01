/**
 * Shared drag-and-drop helpers for media pickers.
 *
 * Three composer styles exist in the app: hidden `<input type="file">` elements
 * (bleep posts, edit modal), transient inputs created on click (chat, comments)
 * and plain forms. These helpers give all of them the same filtering rules and
 * the same "drop here" highlight.
 */

const normaliseAccept = (accept) => String(accept || '')
    .split(',')
    .map((token) => token.trim().toLowerCase())
    .filter(Boolean);

export function fileMatchesAccept(file, accept) {
    const tokens = normaliseAccept(accept);

    if (!tokens.length) return true;

    const type = String(file.type || '').toLowerCase();
    const name = String(file.name || '').toLowerCase();

    return tokens.some((token) => {
        if (token === '*/*' || token === '*') return true;
        if (token.startsWith('.')) return name.endsWith(token);
        if (token.endsWith('/*')) return type.startsWith(token.slice(0, -1));

        return type === token;
    });
}

/**
 * Pull files out of a drop event, keeping only the accepted types.
 *
 * @returns {File[]}
 */
export function filesFromDrop(event, accept = '') {
    const dropped = Array.from(event?.dataTransfer?.files || []);

    return dropped.filter((file) => fileMatchesAccept(file, accept));
}

const isFileDrag = (event) => Array.from(event?.dataTransfer?.types || []).includes('Files');

/**
 * Highlight a drop zone while files hover over it and hand dropped files to
 * `onFiles`. Returns a cleanup function.
 *
 * @param {HTMLElement|null} zone
 * @param {(files: File[], event: DragEvent) => void} onFiles
 * @param {{ accept?: string, activeClass?: string }} [options]
 * @returns {() => void}
 */
export function attachDropZone(zone, onFiles, {
    accept = '',
    activeClass = 'file-drop-active',
    hint = 'Drag & drop here to upload media',
} = {}) {
    if (!zone || typeof onFiles !== 'function') return () => {};

    let depth = 0;
    let hintEl = null;

    const show = () => {
        zone.classList.add(activeClass);

        if (hint && !hintEl) {
            hintEl = document.createElement('div');
            hintEl.className = 'file-drop-hint';
            hintEl.textContent = hint;
            zone.appendChild(hintEl);
        }
    };

    const hide = () => {
        depth = 0;
        zone.classList.remove(activeClass);
        hintEl?.remove();
        hintEl = null;
    };

    const onDragEnter = (event) => {
        if (!isFileDrag(event)) return;
        event.preventDefault();
        depth += 1;
        show();
    };

    const onDragOver = (event) => {
        if (!isFileDrag(event)) return;
        event.preventDefault();
        if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy';
        show();
    };

    const onDragLeave = (event) => {
        if (!isFileDrag(event)) return;
        depth = Math.max(0, depth - 1);
        if (depth === 0) hide();
    };

    const onDrop = (event) => {
        if (!isFileDrag(event)) return;
        event.preventDefault();
        hide();

        const files = filesFromDrop(event, accept);
        if (files.length) onFiles(files, event);
    };

    zone.addEventListener('dragenter', onDragEnter);
    zone.addEventListener('dragover', onDragOver);
    zone.addEventListener('dragleave', onDragLeave);
    zone.addEventListener('drop', onDrop);

    return () => {
        hide();
        zone.removeEventListener('dragenter', onDragEnter);
        zone.removeEventListener('dragover', onDragOver);
        zone.removeEventListener('dragleave', onDragLeave);
        zone.removeEventListener('drop', onDrop);
    };
}

/**
 * Put files into a hidden `<input type="file">` and notify its listeners, so
 * existing picker code runs unchanged after a drop.
 *
 * @param {HTMLInputElement|null} input
 * @param {File[]} files
 * @returns {boolean} true when the browser accepted the assignment
 */
export function assignFilesToInput(input, files) {
    if (!input || !files?.length) return false;

    try {
        const transfer = new DataTransfer();
        files.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));

        return true;
    } catch {
        return false;
    }
}
