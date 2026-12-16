// Clipboard writes must start inside the click/tap gesture. Awaiting a
// network request first (or losing the gesture on an async rejection) makes
// mobile browsers either delay the copy or reject it outright.

/** Synchronous fallback for insecure origins and browsers without the async API. */
export function legacyCopyText(text) {
    if (!text) return false;

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0;font-size:16px;';
    document.body.appendChild(area);

    const selection = document.getSelection();
    const previousRange = selection && selection.rangeCount > 0
        ? selection.getRangeAt(0)
        : null;

    let copied = false;

    try {
        area.focus({ preventScroll: true });
        area.select();
        area.setSelectionRange(0, area.value.length);
        copied = document.execCommand('copy');
    } catch {
        copied = false;
    }

    document.body.removeChild(area);

    if (previousRange && selection) {
        selection.removeAllRanges();
        selection.addRange(previousRange);
    }

    return copied;
}

/**
 * Write text to the clipboard as early as the current task allows.
 * Returns a promise resolving to whether the copy succeeded.
 */
export function copyTextToClipboard(text) {
    if (!text) return Promise.resolve(false);

    if (window.isSecureContext && navigator?.clipboard?.writeText) {
        try {
            const write = navigator.clipboard.writeText(text);

            return Promise.resolve(write).then(
                () => true,
                () => legacyCopyText(text),
            );
        } catch {
            return Promise.resolve(legacyCopyText(text));
        }
    }

    return Promise.resolve(legacyCopyText(text));
}
