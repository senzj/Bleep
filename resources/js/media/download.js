/**
 * Progressive media downloads.
 *
 * A plain `<a download>` gives no feedback on big files, so the browser looks
 * frozen until the save dialog appears. Links marked with `data-media-download`
 * are fetched here instead: the response is streamed, a small progress row is
 * shown, and the finished blob is handed back to the browser as a normal save.
 * If streaming is unavailable the original link still works as a fallback.
 */

const TRAY_ID = 'media-download-tray';

let installed = false;

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
})[character]);

const formatBytes = (bytes) => {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';

    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));

    return `${(bytes / 1024 ** index).toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
};

const fileNameFromUrl = (url) => {
    const path = String(url || '').split('?')[0].split('#')[0].split('/').filter(Boolean).pop();

    if (!path) return 'media';

    try {
        return decodeURIComponent(path);
    } catch {
        return path;
    }
};

const tray = () => {
    let node = document.getElementById(TRAY_ID);

    if (!node) {
        node = document.createElement('div');
        node.id = TRAY_ID;
        node.className = 'fixed bottom-4 left-4 z-85 flex w-[min(92vw,22rem)] flex-col gap-2';
        node.setAttribute('aria-live', 'polite');
        node.setAttribute('aria-label', 'Media downloads');
        document.body.appendChild(node);
    }

    return node;
};

const createRow = (name, onCancel) => {
    const row = document.createElement('div');
    row.className = 'rounded-xl border border-base-300 bg-base-100 p-3 shadow-2xl';
    row.setAttribute('role', 'status');
    row.innerHTML = `
        <div class="flex items-start gap-2">
            <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md bg-primary/15 text-primary">
                <i data-lucide="download" class="h-4 w-4"></i>
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs font-semibold" title="${escapeHtml(name)}">${escapeHtml(name)}</p>
                <p class="truncate text-[0.6875rem] text-base-content/60" data-download-meta>Starting…</p>
            </div>
            <button type="button" class="btn btn-ghost btn-xs" data-download-cancel aria-label="Cancel download">
                <i data-lucide="x" class="h-3.5 w-3.5"></i>
            </button>
        </div>
        <progress class="progress progress-primary mt-2 h-1.5 w-full" max="100"></progress>
    `;

    row.querySelector('[data-download-cancel]')?.addEventListener('click', onCancel);
    tray().appendChild(row);
    window.createLucideIcons?.(row);

    return {
        node: row,
        meta: row.querySelector('[data-download-meta]'),
        bar: row.querySelector('progress'),
        remove: () => row.remove(),
    };
};

const nativeDownload = (url, filename) => {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.rel = 'noopener';
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
};

const saveBlob = (blob, filename) => {
    const objectUrl = URL.createObjectURL(blob);

    nativeDownload(objectUrl, filename);

    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 30000);
};

/**
 * Fetch a media file while painting progress into the download tray.
 *
 * @param {string} url
 * @param {string} [filename]
 */
export async function downloadMedia(url, filename = fileNameFromUrl(url)) {
    if (!url) return;

    const controller = new AbortController();
    const row = createRow(filename, () => controller.abort());

    let lastPaint = 0;

    const paint = (received, total, force = false) => {
        const now = performance.now();

        if (!force && now - lastPaint < 100) return;
        lastPaint = now;

        if (total > 0) {
            const percent = Math.min(100, Math.round((received / total) * 100));
            row.bar?.setAttribute('value', String(percent));
            if (row.meta) row.meta.textContent = `Downloading… ${percent}% of ${formatBytes(total)}`;

            return;
        }

        row.bar?.removeAttribute('value');
        if (row.meta) row.meta.textContent = `Downloading… ${formatBytes(received)}`;
    };

    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (!response.ok) {
            throw new Error(`Download failed with status ${response.status}`);
        }

        const total = Number(response.headers.get('Content-Length')) || 0;
        const type = response.headers.get('Content-Type') || 'application/octet-stream';

        if (!response.body || typeof response.body.getReader !== 'function') {
            const blob = await response.blob();
            saveBlob(blob, filename);
            row.remove();

            return;
        }

        const reader = response.body.getReader();
        const chunks = [];
        let received = 0;

        paint(0, total, true);

        for (;;) {
            const { done, value } = await reader.read();

            if (done) break;

            chunks.push(value);
            received += value.byteLength;
            paint(received, total);
        }

        if (row.meta) row.meta.textContent = 'Saving…';
        row.bar?.setAttribute('value', '100');

        saveBlob(new Blob(chunks, { type }), filename);
        row.remove();
    } catch (error) {
        row.remove();

        if (error?.name === 'AbortError') {
            return;
        }

        // Cross-origin files and servers without CORS still work through the
        // browser's own download path. Better a quiet fallback than a failure.
        console.warn('[media] download could not be streamed, using the browser', error);
        nativeDownload(url, filename);
    }
}

/**
 * Turn every `<a data-media-download>` into a streaming download.
 *
 * Installed once from the main bundle so posts, the viewer and chat all share
 * the same behaviour without each component wiring its own handler.
 */
export function installMediaDownloads() {
    if (installed) return;
    installed = true;

    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (document.body.dataset.mediaDownloads !== '1') {
            return;
        }

        const link = event.target.closest?.('a[data-media-download]');
        if (!link) return;

        const url = link.getAttribute('href');
        if (!url || url === '#') return;

        event.preventDefault();
        downloadMedia(url, link.getAttribute('download') || fileNameFromUrl(url));
    }, true);
}
