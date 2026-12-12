// Entry point (keep this path in your @vite([...]) list). It only wires the
// feature modules together; the actual logic lives in ./video/*.
import { bindPlaybackPolicy, createVideoObserver, pauseAllVideos } from './video/autoplay.js';
import { attachCustomVideoControls } from './video/controls/index.js';
import { GUEST_AUTOPLAY_STORAGE_KEY, installMenuDismissal } from './video/controls/settings.js';
import { bindPersistence, getStoredVideoVolume } from './video/persistence.js';
import { reloadVideo, requestVideoLoad } from './video/queue.js';

window.requestVideoLoad = requestVideoLoad;
window.reloadVideo = reloadVideo;

// Guests have no account row for the autoplay preference, so restore the
// choice they made in this browser before any observer starts.
if (document.body?.dataset?.authenticated !== '1') {
    try {
        const stored = window.localStorage.getItem(GUEST_AUTOPLAY_STORAGE_KEY);
        if (stored === '0' || stored === '1') {
            document.body.dataset.autoplayVideos = stored;
        }
    } catch {
        // Blocked storage: the server default still applies.
    }
}

// Clears the shimmer as soon as the video has metadata, whoever set its source.
function clearSkeletonWhenReady(video) {
    const frame = video.closest('.media-pending');
    if (!frame) return;

    const clear = () => frame.classList.remove('media-pending');

    if (video.readyState >= 1) return clear();

    ['loadedmetadata', 'loadeddata', 'canplay', 'error'].forEach((type) =>
        video.addEventListener(type, clear, { once: true })
    );
}

/**
 * Initialize video players with volume persistence
 */
function initVideoPlayers(container = document) {
    if (container instanceof Event) container = document;
    if (!container || typeof container.querySelectorAll !== 'function') container = document;

    const videoElements = container.querySelectorAll('video');
    if (videoElements.length === 0) return;

    const storedVolume = getStoredVideoVolume();
    const observer = createVideoObserver();

    videoElements.forEach((video) => {
        if (video.dataset.volumeInitialized === 'true') return;
        video.dataset.volumeInitialized = 'true';

        try {
            if (Number.isFinite(storedVolume)) {
                video.volume = Math.min(1, Math.max(0, storedVolume));
            }

            const isViewerVideo = video.id === 'media-modal-video';

            clearSkeletonWhenReady(video);                       // 0
            attachCustomVideoControls(video, { viewer: isViewerVideo }); // 1

            if (observer && !isViewerVideo) observer.observe(video);     // 2

            if (!video.hasAttribute('data-no-autoplay')) {               // 3
                window.bleepMediaPolicy?.attachPlayerControls(video);
            }

            // nsfw.js clears data-volume-initialized on every Hide, so without
            // this guard each Hide/View cycle stacks another set of listeners.
            if (video.dataset.playerBound !== '1') {
                video.dataset.playerBound = '1';
                bindPlaybackPolicy(video);                               // 4
                bindPersistence(video);                                  // 5
            }
        } catch (error) {
            console.error('[video] player init failed', video, error);
        }
    });
}

// Make globally accessible
window.initVideoPlayers = initVideoPlayers;
window.pauseAllVideos = pauseAllVideos;

installMenuDismissal();

// Initialize on page load. The custom player controls are enhancement work,
// so they run after the browser has painted the page and can accept input.
document.addEventListener('DOMContentLoaded', () => {
    const start = () => initVideoPlayers();

    if (window.whenIdle) {
        window.whenIdle(start, 1500);
    } else {
        window.setTimeout(start, 1);
    }
});

// Reinitialize when new content is loaded
document.addEventListener('bleeps:media:hydrated', () => {
    setTimeout(() => initVideoPlayers(), 100);
});
