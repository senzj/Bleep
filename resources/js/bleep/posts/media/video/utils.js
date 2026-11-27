// Small, dependency-free helpers shared by the video modules.

export function formatVideoTime(seconds) {
    if (!Number.isFinite(seconds) || seconds < 0) return '0:00';

    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60).toString().padStart(2, '0');

    return `${mins}:${secs}`;
}

/** Render any <i data-lucide> inside `root`. */
export function renderIcons(root) {
    if (!root) return;

    if (typeof window.createLucideIcons === 'function') {
        window.createLucideIcons(root);
    } else {
        window.lucide?.createIcons?.({ nodes: root.querySelectorAll('[data-lucide]') });
    }
}

/** Swap the icon inside a control slot. */
export function setControlIcon(slot, name) {
    if (!slot) return;

    slot.innerHTML = `<i data-lucide="${name}" class="h-4 w-4"></i>`;
    renderIcons(slot);
}
