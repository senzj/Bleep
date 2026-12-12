// Control: current time + seek bar + duration, with a hover/hold thumbnail.
import { formatVideoTime } from '../utils.js';
import { videoSrc } from '../source.js';

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// Show a small spinner on the seek thumbnail while its frame loads.
const SHOW_PREVIEW_LOADING = true;

export const timeline = {
    name: 'timeline',

    html: () => `
        <span data-video-current class="w-9 shrink-0 text-right font-mono text-[11px] tabular-nums">0:00</span>
        <input type="range" data-video-seek min="0" max="1000" value="0" step="1"
            class="bleep-video-seek" aria-label="Seek video">
        <span data-video-duration class="w-9 shrink-0 font-mono text-[11px] tabular-nums text-white/70 max-[359px]:hidden">0:00</span>
    `,

    mount({ video, bar }) {
        const currentEl = bar.querySelector('[data-video-current]');
        const durationEl = bar.querySelector('[data-video-duration]');
        const seekEl = bar.querySelector('[data-video-seek]');

        const hasDuration = () => Number.isFinite(video.duration) && video.duration > 0;

        let dragging = false;
        let touchScrub = false; // touch: preview while held, seek on release

        const paintFill = (pct) => seekEl?.style.setProperty('--seek', `${pct / 10}%`);

        // Grey segment = how far the browser has downloaded from the current position.
        const paintBuffered = () => {
            if (!seekEl) return;

            let end = 0;

            if (hasDuration()) {
                const t = video.currentTime || 0;
                const ranges = video.buffered;

                for (let i = 0; i < ranges.length; i++) {
                    if (t >= ranges.start(i) - 0.25 && t <= ranges.end(i) + 0.25) {
                        end = ranges.end(i);
                        break;
                    }
                }
            }

            const pct = hasDuration() ? Math.min(100, (end / video.duration) * 100) : 0;
            seekEl.style.setProperty('--buffered', `${pct}%`);
        };

        const syncTime = () => {
            const duration = hasDuration() ? video.duration : 0;
            const current = Number.isFinite(video.currentTime) ? video.currentTime : 0;

            if (currentEl && !touchScrub) currentEl.textContent = formatVideoTime(current);
            if (durationEl) durationEl.textContent = formatVideoTime(duration);

            if (seekEl && !dragging) {
                const pct = duration > 0 ? Math.round((current / duration) * 1000) : 0;
                seekEl.value = String(pct);
                paintFill(pct);
            }

            paintBuffered();
        };

        // Preview thumbnail
        let preview = null;
        let previewVideo = null;
        let previewTime = null;
        let pendingTime = null;
        let seeking = false;
        let seekGuard = 0;
        let seekToken = 0;
        let spinner = null;
        let lastFrameTime = null;
        let frameTimer = 0;

        // The viewer reuses one <video> for every clip. The preview must follow
        // the current source instead of staying bound to the first frame it saw.
        const syncPreviewSource = () => {
            if (!previewVideo) return;

            const src = videoSrc(video);
            if (!src || previewVideo.dataset.previewSrc === src) return;

            previewVideo.dataset.previewSrc = src;
            previewVideo.src = src;
            preview.classList.remove('has-frame', 'is-loading');
            lastFrameTime = null;
            pendingTime = null;
            seeking = false;
            window.clearTimeout(seekGuard);
        };

        const ensurePreview = () => {
            if (preview) return;

            preview = document.createElement('div');
            preview.className = 'bleep-video-preview';
            preview.setAttribute('aria-hidden', 'true');

            previewVideo = document.createElement('video');
            previewVideo.muted = true;
            previewVideo.playsInline = true;
            previewVideo.preload = 'metadata';
            previewVideo.tabIndex = -1;
            previewVideo.disablePictureInPicture = true;
            // Keep the player scripts away from this helper element.
            previewVideo.dataset.volumeInitialized = 'true';
            previewVideo.setAttribute('data-no-autoplay', '');
            previewVideo.setAttribute('data-native-controls', '');

            if (SHOW_PREVIEW_LOADING) {
                spinner = document.createElement('span');
                spinner.className = 'bleep-video-preview__spinner loading loading-spinner loading-xs';
                spinner.setAttribute('aria-hidden', 'true');
            }

            previewTime = document.createElement('span');
            previewTime.className = 'bleep-video-preview__time';

            preview.append(...[previewVideo, spinner, previewTime].filter(Boolean));
            bar.appendChild(preview);

            previewVideo.addEventListener('loadedmetadata', () => {
                if (previewVideo.videoWidth && previewVideo.videoHeight) {
                    preview.style.setProperty('--preview-ratio', `${previewVideo.videoWidth} / ${previewVideo.videoHeight}`);
                }
            });

            previewVideo.addEventListener('seeked', () => {
                // A late event from an aborted seek must not clear the spinner
                // for the seek that is actually in flight.
                if (!seeking) return;

                window.clearTimeout(seekGuard);

                if (previewVideo.readyState >= 2 && previewVideo.videoWidth > 0) {
                    preview.classList.add('has-frame');
                }

                const next = pendingTime;
                pendingTime = null;
                seeking = false;

                if (next !== null) {
                    requestFrame(next);
                } else {
                    preview.classList.remove('is-loading');
                }
            });

            previewVideo.addEventListener('error', () => {
                seeking = false;
                pendingTime = null;
                window.clearTimeout(seekGuard);
                preview.classList.remove('has-frame', 'is-loading');
            });

            syncPreviewSource();
        };

        // One seek at a time: fast pointer movement keeps only the latest target.
        const requestFrame = (time) => {
            if (!previewVideo) return;

            // A frame within a fifth of a second of the last one looks identical
            // but costs another range request. Skip it.
            if (lastFrameTime !== null
                && Math.abs(time - lastFrameTime) < 0.2
                && preview.classList.contains('has-frame')) {
                return;
            }

            if (SHOW_PREVIEW_LOADING) preview.classList.add('is-loading');

            if (seeking) {
                pendingTime = time;

                return;
            }

            seeking = true;
            lastFrameTime = time;

            const token = ++seekToken;

            // An aborted seek never fires `seeked`. Without this the spinner
            // stayed up forever once the browser started coalescing seeks.
            // On timeout, drop the stale seek and run the newest target.
            window.clearTimeout(seekGuard);
            seekGuard = window.setTimeout(() => {
                if (token !== seekToken) return;

                seeking = false;
                preview.classList.remove('is-loading');

                const next = pendingTime;
                pendingTime = null;

                if (next !== null) requestFrame(next);
            }, 900);

            try {
                if (typeof previewVideo.fastSeek === 'function') {
                    previewVideo.fastSeek(time);
                } else {
                    previewVideo.currentTime = time;
                }
            } catch {
                seeking = false;
                preview.classList.remove('is-loading');
            }
        };

        const fractionAt = (clientX) => {
            const rect = seekEl.getBoundingClientRect();

            return rect.width > 0 ? clamp((clientX - rect.left) / rect.width, 0, 1) : 0;
        };

        // Coalesce pointer movement into one frame request. Without this a
        // drag across the bar issued a seek (and a range request) per event.
        const scheduleFrame = (time) => {
            window.clearTimeout(frameTimer);
            frameTimer = window.setTimeout(() => requestFrame(time), 90);
        };

        const showPreview = (clientX) => {
            if (!hasDuration()) return;

            ensurePreview();

            const fraction = fractionAt(clientX);
            const time = fraction * video.duration;
            const seekRect = seekEl.getBoundingClientRect();
            const barRect = bar.getBoundingClientRect();
            const half = preview.offsetWidth / 2;
            const center = seekRect.left + fraction * seekRect.width - barRect.left;

            preview.style.left = `${clamp(center, half + 4, barRect.width - half - 4)}px`;
            previewTime.textContent = formatVideoTime(time);
            preview.classList.add('is-visible');

            scheduleFrame(time);

            return fraction;
        };

        const hidePreview = () => {
            window.clearTimeout(frameTimer);
            // The in-flight seek may still land; its guard will release the
            // lock. Drop any queued target for the preview we just hid.
            pendingTime = null;
            preview?.classList.remove('is-visible', 'is-loading');
        };

        // Seeking
        const seekToFraction = (fraction) => {
            if (!hasDuration()) return;

            video.currentTime = fraction * video.duration;
        };

        seekEl?.addEventListener('pointerdown', (event) => {
            dragging = true;
            touchScrub = event.pointerType !== 'mouse';

            try {
                seekEl.setPointerCapture(event.pointerId);
            } catch {
                /* best effort */
            }

            showPreview(event.clientX);
        });

        seekEl?.addEventListener('pointermove', (event) => {
            // Mouse hover (no button) or any active drag.
            if (event.pointerType === 'mouse' || dragging) {
                const fraction = showPreview(event.clientX);

                if (touchScrub && fraction !== undefined) {
                    paintFill(fraction * 1000);
                    currentEl.textContent = formatVideoTime(fraction * video.duration);
                }
            }
        });

        seekEl?.addEventListener('pointerleave', (event) => {
            if (event.pointerType === 'mouse' && !dragging) hidePreview();
        });

        const finish = (event, commit) => {
            if (!dragging) return;

            if (touchScrub && commit) {
                seekToFraction(fractionAt(event.clientX));
            }

            dragging = false;
            touchScrub = false;
            hidePreview();
            syncTime();
        };

        seekEl?.addEventListener('pointerup', (event) => finish(event, true));
        seekEl?.addEventListener('pointercancel', (event) => finish(event, false));

        // Mouse and keyboard seek live. Touch waits for release.
        seekEl?.addEventListener('input', () => {
            if (!hasDuration()) return;

            paintFill(Number(seekEl.value));

            if (touchScrub) return;

            video.currentTime = (Number(seekEl.value) / 1000) * video.duration;
        });

        video.addEventListener('loadedmetadata', syncTime);
        video.addEventListener('durationchange', syncTime);
        video.addEventListener('timeupdate', syncTime);
        video.addEventListener('ended', syncTime);
        video.addEventListener('progress', paintBuffered);
        video.addEventListener('seeked', paintBuffered);
        video.addEventListener('canplay', paintBuffered);

        video.addEventListener('loadstart', syncPreviewSource);
        video.addEventListener('emptied', syncPreviewSource);
        video.addEventListener('durationchange', syncPreviewSource);

        syncTime();
    },
};
