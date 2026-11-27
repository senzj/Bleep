/**
 * Read the playback length of an audio or video file in the browser.
 *
 * Uploads carry the duration with the post/message so players can show the
 * real length before the media itself has been fetched or played.
 */

const TIMEOUT_MS = 8000;

const isTimedMedia = (file) => file instanceof File
    && (file.type.startsWith('audio/') || file.type.startsWith('video/'));

export function readMediaDuration(file) {
    if (!isTimedMedia(file)) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const element = document.createElement(file.type.startsWith('video/') ? 'video' : 'audio');
        const objectUrl = URL.createObjectURL(file);
        let settled = false;

        const finish = (seconds) => {
            if (settled) return;
            settled = true;

            window.clearTimeout(timer);
            element.removeAttribute('src');
            element.load?.();
            URL.revokeObjectURL(objectUrl);

            resolve(Number.isFinite(seconds) && seconds > 0 ? Math.round(seconds) : null);
        };

        const timer = window.setTimeout(() => finish(null), TIMEOUT_MS);

        element.preload = 'metadata';
        element.onloadedmetadata = () => finish(element.duration);
        element.onerror = () => finish(null);
        element.src = objectUrl;
    });
}

export function readMediaDurations(files) {
    return Promise.all([...files].map((file) => readMediaDuration(file)));
}
