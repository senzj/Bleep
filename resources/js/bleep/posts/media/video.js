// Entry point (keep this path in your @vite([...]) list). It only wires the
// feature modules together; the actual logic lives in ./video/*.
import { bindPlaybackPolicy, createVideoObserver, pauseAllVideos } from './video/autoplay.js';
import { attachCustomVideoControls } from './video/controls/index.js';
import { installMenuDismissal } from './video/controls/settings.js';
import { bindPersistence, getStoredVideoVolume } from './video/persistence.js';

/**
 * Initialize video players with volume persistence
 */
function initVideoPlayers(container = document) {
    // If container is an event object, use document instead
    if (container instanceof Event) {
        container = document;
    }

    // Ensure container has querySelectorAll method
    if (!container || typeof container.querySelectorAll !== 'function') {
        container = document;
    }

    const videoElements = container.querySelectorAll('video');

    if (videoElements.length === 0) return;

    const storedVolume = getStoredVideoVolume();
    const observer = createVideoObserver();

    videoElements.forEach((video) => {
        // Skip if already initialized
        if (video.dataset.volumeInitialized === 'true') return;
        video.dataset.volumeInitialized = 'true';

        video.volume = storedVolume;

        // The expanded viewer may use the custom chrome even though it opts
        // out of feed autoplay.
        const isViewerVideo = video.id === 'media-modal-video';

        // 1. UI: swap the browser's controls for the themed custom bar.
        attachCustomVideoControls(video, { viewer: isViewerVideo });

        // 2. Autoplay when in view (feed videos only).
        if (observer && !isViewerVideo) {
            observer.observe(video);
        }

        // 3. Off-screen mode + mini-player controls (skipped for comment videos).
        if (!video.hasAttribute('data-no-autoplay')) {
            window.bleepMediaPolicy?.attachPlayerControls(video);
        }

        // 4. Single-player rule + remembering explicit pauses.
        bindPlaybackPolicy(video);

        // 5. Remembered volume / playback position.
        bindPersistence(video);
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
