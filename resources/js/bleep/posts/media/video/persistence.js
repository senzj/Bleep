// Remembered volume + (opt-in) playback position. Nothing else touches localStorage.
import { videoSrc } from './source.js';

const VIDEO_VOLUME_STORAGE_KEY = 'bleepVideoVolume';
const POSITION_STORAGE_PREFIX = 'bleepMediaPosition:';

export const rememberPositions = () =>
    document.body?.dataset?.rememberMediaPosition === '1';

// ── Position ───────────────────────────────────────────────────────────────

function getStoredVideoPosition(src) {
    if (!src) return null;

    try {
        const value = parseFloat(localStorage.getItem(POSITION_STORAGE_PREFIX + src));

        return Number.isFinite(value) && value > 0 ? value : null;
    } catch {
        return null;
    }
}

function setStoredVideoPosition(src, seconds) {
    if (!src) return;

    try {
        if (!Number.isFinite(seconds) || seconds <= 0) {
            localStorage.removeItem(POSITION_STORAGE_PREFIX + src);
            return;
        }

        localStorage.setItem(POSITION_STORAGE_PREFIX + src, String(seconds));
    } catch { /* no-op */ }
}

export function restoreStoredVideoPosition(video) {
    if (!rememberPositions()) return;

    const saved = getStoredVideoPosition(videoSrc(video));

    if (
        saved &&
        Number.isFinite(video.duration) &&
        saved < video.duration - 2 &&
        video.dataset.positionRestored !== '1'
    ) {
        video.dataset.positionRestored = '1';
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

    let lastSavedAt = 0;

    video.addEventListener('loadedmetadata', () => {
        restoreStoredVideoPosition(video);
    });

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
