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
    if (!rememberPositions() || video.dataset.positionRestored === '1') return false;

    const saved = getStoredVideoPosition(videoSrc(video));

    if (!saved) return false;

    // Duration is not always available the moment metadata arrives; later
    // events retry until it is.
    if (!Number.isFinite(video.duration) || video.duration <= 0) return false;
    if (saved >= video.duration - 2) {
        video.dataset.positionRestored = '1';

        return false;
    }

    video.dataset.positionRestored = '1';

    if (Math.abs(video.currentTime - saved) > 0.25) {
        try {
            video.currentTime = saved;
        } catch {
            delete video.dataset.positionRestored;

            return false;
        }
    }

    video.dispatchEvent(new CustomEvent('bleep:video-position-restored', {
        detail: { position: saved },
    }));

    return true;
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

/** Save the current playback position for one video (respects the preference). */
export function saveVideoPosition(video) {
    if (!rememberPositions()) return;
    if (video.ended) return;

    const src = videoSrc(video);
    if (!src || !Number.isFinite(video.currentTime) || video.currentTime <= 0) return;

    setStoredVideoPosition(src, video.currentTime);
}

/** Attach the listeners that save volume and position for one <video>. */
export function bindPersistence(video) {
    // Save volume when the viewer changes it (muting doesn't overwrite it).
    video.addEventListener('volumechange', () => {
        if (!video.muted) {
            setStoredVideoVolume(video.volume);
        }
    });

    // Window/document handlers must skip detached players (for example a
    // chat video unmounted after switching conversations) so an old element
    // cannot overwrite a newer position for the same source.
    const savePosition = () => {
        if (!video.isConnected) return;
        saveVideoPosition(video);
    };

    let positionRestoreRetry = 0;
    let restoreAttempts = 0;
    let restoredSrc = '';

    const clearPositionRestore = () => {
        if (!positionRestoreRetry) return;

        window.clearTimeout(positionRestoreRetry);
        positionRestoreRetry = 0;
    };

    const restore = () => {
        const src = videoSrc(video);

        if (!src) return false;

        if (restoredSrc && restoredSrc !== src) {
            delete video.dataset.positionRestored;
            restoredSrc = '';
            restoreAttempts = 0;
        }

        if (restoreStoredVideoPosition(video)) {
            restoredSrc = src;
            clearPositionRestore();

            return true;
        }

        return video.dataset.positionRestored === '1' && restoredSrc === src;
    };

    const schedulePositionRestoreRetry = () => {
        if (!video.isConnected) return;
        if (video.dataset.positionRestored === '1' || !rememberPositions()) return;
        if (!getStoredVideoPosition(videoSrc(video))) return;
        if (restoreAttempts >= 16) return;

        clearPositionRestore();
        positionRestoreRetry = window.setTimeout(() => {
            positionRestoreRetry = 0;
            if (!video.isConnected) return;
            restoreAttempts += 1;

            if (!restore()) {
                schedulePositionRestoreRetry();
            }
        }, 250);
    };

    const onPositionEvent = () => {
        restoreAttempts = 0;

        if (!restore()) {
            schedulePositionRestoreRetry();
        }
    };

    // The lazy loader may finish before this player is initialised, so ask
    // once straight away as well as on every metadata-bearing event.
    video.addEventListener('loadedmetadata', onPositionEvent);
    video.addEventListener('loadeddata', onPositionEvent);
    video.addEventListener('durationchange', onPositionEvent);
    video.addEventListener('canplay', onPositionEvent, { once: true });

    // A source swap (viewer reuse / lazy load) must allow restoring the new file.
    video.addEventListener('loadstart', () => {
        const src = videoSrc(video);

        if (src && restoredSrc && src !== restoredSrc) {
            delete video.dataset.positionRestored;
            restoredSrc = '';
            restoreAttempts = 0;
        }
    });

    if (video.readyState >= 1) {
        onPositionEvent();
    } else {
        schedulePositionRestoreRetry();
    }

    let lastSavedAt = 0;

    video.addEventListener('timeupdate', () => {
        const now = Date.now();
        if (now - lastSavedAt > 2000) {
            lastSavedAt = now;
            savePosition();
        }
    });

    video.addEventListener('pause', () => saveVideoPosition(video));
    video.addEventListener('seeked', () => saveVideoPosition(video));
    video.addEventListener('ended', () => {
        setStoredVideoPosition(videoSrc(video), 0);
    });

    window.addEventListener('pagehide', savePosition);
    window.addEventListener('beforeunload', savePosition);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            savePosition();
        }
    });
}
