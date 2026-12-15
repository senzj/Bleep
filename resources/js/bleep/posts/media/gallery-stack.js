// Animates small Blade media galleries before the viewer opens. Image-only
// galleries of 1-3 items morph the clicked frame toward the viewer centre.
// Larger galleries and galleries with video open directly. The viewer itself
// is untouched.
const MORPH_MS = 240;

const reduceMotion = () =>
    window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;

const openViewer = (tile) => {
    if (!tile) return;

    if (typeof window.bleepOpenMediaViewer === 'function') {
        window.bleepOpenMediaViewer(tile);
        return;
    }

    // Fallback: drop the animation marker first so the viewer's own capture
    // listener does not bounce the click back into this script.
    const marker = tile.closest('[data-gallery-morph]');
    marker?.removeAttribute('data-gallery-morph');
    tile.click();
};

const morphOpen = (tile) => {
    const media = tile.querySelector('img, video');
    if (!media || reduceMotion() || typeof media.animate !== 'function') {
        openViewer(tile);
        return;
    }

    // A lazyloaded tile that has not fetched its frame yet would animate an
    // empty box, so open the viewer directly.
    const hasFrame = media.currentSrc
        || media.getAttribute('src')
        || media.querySelector('source')?.getAttribute('src');
    if (!hasFrame) {
        openViewer(tile);
        return;
    }

    const rect = media.getBoundingClientRect();
    const clone = media.cloneNode(true);
    clone.style.cssText = [
        'position:fixed',
        `left:${rect.left}px`,
        `top:${rect.top}px`,
        `width:${rect.width}px`,
        `height:${rect.height}px`,
        'object-fit:cover',
        'border-radius:0.75rem',
        'pointer-events:none',
        'z-index:200',
    ].join(';');
    clone.removeAttribute('controls');
    document.body.appendChild(clone);

    openViewer(tile);

    const scale = Math.min(
        (window.innerWidth * 0.95) / Math.max(rect.width, 1),
        (window.innerHeight * 0.85) / Math.max(rect.height, 1),
    );
    const cx = window.innerWidth / 2 - (rect.left + rect.width / 2);
    const cy = window.innerHeight / 2 - (rect.top + rect.height / 2);

    window.requestAnimationFrame(() => {
        clone.animate(
            [
                { transform: 'translate3d(0, 0, 0) scale(1)', opacity: 1 },
                { transform: `translate3d(${cx}px, ${cy}px, 0) scale(${scale})`, opacity: 1 },
            ],
            { duration: MORPH_MS, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)', fill: 'forwards' },
        ).finished
            .catch(() => {})
            .then(() => clone.remove());
    });
};

document.addEventListener('click', (event) => {
    // NSFW reveal/hide controls and any real control must keep their own click.
    if (event.target.closest('button, a, input, textarea, select')) return;

    const morph = event.target.closest('[data-gallery-morph]');
    if (!morph) return;

    const tile = event.target.closest('[data-media-index]');
    if (!tile) return;

    event.preventDefault();
    event.stopPropagation();
    morphOpen(tile);
}, false);
