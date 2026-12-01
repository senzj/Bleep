// Remembered volume + (opt-in) playback position. Nothing else touches localStorage.
import { videoSrc } from './source.js';

const VIDEO_VOLUME_STORAGE_KEY = 'bleepVideoVolume';
const POSITION_STORAGE_PREFIX = 'bleepMediaPosition:';

export const rememberPositions = () =>
    document.body?.dataset?.rememberMediaPosition === '1';

// Positions are keyed by path, not the full origin. The same video then resumes
// whether the page was opened on localhost, a LAN address or the production
// host, and loading a lazy `data-src` (a relative URL) matches the absolute
// `currentSrc` written while it played.
function positionKey(src) {
    if (!src) return '';

    try {
        const url = new URL(src, window.location.origin);

        return `${url.pathname}${url.search}`;
    } catch {
        return src;
    }
}

// ── Position ───────────────────────────────────────────────────────────────

function getStoredVideoPosition(src) {
    if (!src) return null;

    try {
        const value = parseFloat(localStorage.getItem(POSITION_STORAGE_PREFIX + positionKey(src)));

        return Number.isFinite(value) && value > 0 ? value : null;
    } catch {
        return null;
    }
}

function setStoredVideoPosition(src, seconds) {
    if (!src) return;

    try {
        if (!Number.isFinite(seconds) || seconds <= 0) {
            localStorage.removeItem(POSITION_STORAGE_PREFIX + positionKey(src));
            return;
        }

        localStorage.setItem(POSITION_STORAGE_PREFIX + positionKey(src), String(seconds));
    } catch { /* no-op */ }
}

export function restoreStoredVideoPosition(video) {
    if (!rememberPositions() || video.dataset.positionRestored === '1') return;

    const saved = getStoredVideoPosition(videoSrc(video));

    if (!saved) return;

    // Duration is not always available the moment metadata arrives; later
    // events retry until it is.
    if (!Number.isFinite(video.duration) || video.duration <= 0) return;
    if (saved >= video.duration - 2) return;

    video.dataset.positionRestored = '1';

    if (Math.abs(video.currentTime - saved) > 0.25) {
        video.currentTime = saved;
    }
}

// ── Volume ─────────────────────────────────────────────────────────────────

export function getStoredVideoVolume() {
    try {
        const raw = localStorage.getItem(VIDEO_VOLUME_STORAGE_KEY);
        const vol = parseFloat(raw);
        return Number.isFinite(vol) ? Math.min(Math.max(vol, 0), 1) : 1;
    } catch {
        return 1;
    }
}

export function setStoredVideoVolume(vol) {
    try {
        localStorage.setItem(VIDEO_VOLUME_STORAGE_KEY, String(vol));
    } catch {
        /* no-op */
    }
}

// Keep the body flag in step when the preference is changed on the settings
// page (saved with fetch, so the page is not reloaded).
window.addEventListener('preference:updated', (event) => {
    if (event.detail?.key !== 'remember_media_position') return;

    document.body.dataset.rememberMediaPosition = event.detail.value ? '1' : '0';
});

// ── Wiring ─────────────────────────────────────────────────────────────────

/** Attach the listeners that save volume and position for one <video>. */
export function bindPersistence(video) {
    // Save volume when the viewer changes it (muting doesn't overwrite it).
    video.addEventListener('volumechange', () => {
        if (!video.muted) {
            setStoredVideoVolume(video.volume);
        }
    });

    const savePosition = () => {
        if (!rememberPositions()) return;

        const src = videoSrc(video);
        if (!src || video.currentTime <= 0) return;

        setStoredVideoPosition(src, video.currentTime);
    };

    const restore = () => restoreStoredVideoPosition(video);

    // The lazy loader may finish before this player is initialised, so ask
    // once straight away as well as on every metadata-bearing event.
    video.addEventListener('loadedmetadata', restore);
    video.addEventListener('durationchange', restore);
    video.addEventListener('canplay', restore, { once: true });

    if (video.readyState >= 1) {
        restore();
    }

    let lastSavedAt = 0;

    video.addEventListener('timeupdate', () => {
        const now = Date.now();
        if (now - lastSavedAt > 2000) {
            lastSavedAt = now;
            savePosition();
        }
    });

    video.addEventListener('pause', savePosition);
    video.addEventListener('ended', () => {
        setStoredVideoPosition(videoSrc(video), 0);
    });
    window.addEventListener('pagehide', savePosition);
}
