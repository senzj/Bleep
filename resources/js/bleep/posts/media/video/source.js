// Everything about *where* a video's bytes come from.

export const videoSrc = (video) => {
    const source = video.querySelector('source');

    return video.getAttribute('src')
        || video.currentSrc
        || source?.src
        || source?.dataset?.src
        || '';
};

/** Load a deferred <source data-src> if needed. Returns true if it loaded one. */
export function loadVideoSource(video) {
    const source = video.querySelector('source[data-src], source[data-media-src]');
    if (source) {
        const src = source.dataset.src || source.dataset.mediaSrc;
        if (src && !source.src) {
            source.src = src;
            source.removeAttribute('data-src');
            source.removeAttribute('data-media-src');
            video.load();
            window.clearMediaPending?.(video);
            return true; // Source was loaded
        }
    }
    return false; // Source already loaded or no source
}

export function isVideoSourceLoaded(video) {
    const source = video.querySelector('source');
    const src = video.currentSrc || video.getAttribute('src') || source?.src || '';

    return src !== '' && !src.startsWith('about:');
}
