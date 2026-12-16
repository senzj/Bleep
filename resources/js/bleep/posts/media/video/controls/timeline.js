// Control: current time + seek bar + duration, with a hover/hold thumbnail.
import { formatVideoTime } from '../utils.js';
import { videoSrc } from '../source.js';

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// Show a small spinner on the seek thumbnail while its frame loads.
const SHOW_PREVIEW_LOADING = true;

// Snap requests to a thin grid so small pointer jitter reuses the cached frame
// instead of asking the browser for another range request.
const FRAME_STEP = 0.5;
const FRAME_CACHE_LIMIT = 48;
const SEEK_GUARD_MS = 1200;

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
        let previewFrame = null;
        let previewTime = null;
        let pendingTime = null;
        let seeking = false;
        let seekGuard = 0;
        let seekToken = 0;
        let spinner = null;
        let lastFrameTime = null;
        let frameTimer = 0;
        let activeTarget = null;
        let latestTarget = null;
        let captureCanvas = null;
        const frameCache = new Map();

        const frameKey = (src, time) => `${src}#${time.toFixed(2)}`;

        const cacheFrame = (key, dataUrl) => {
            frameCache.delete(key);
            frameCache.set(key, dataUrl);

            while (frameCache.size > FRAME_CACHE_LIMIT) {
                frameCache.delete(frameCache.keys().next().value);
            }
        };

        // Decode the frame from the helper element into a data URL. The still
        // image then paints instantly when the pointer visits it again.
        const captureFrame = (key) => {
            if (
                !previewVideo
                || previewVideo.readyState < 2
                || previewVideo.videoWidth <= 0
                || previewVideo.videoHeight <= 0
            ) {
                return '';
            }

            if (!captureCanvas) {
                captureCanvas = document.createElement('canvas');
            }

            const width = Math.min(320, previewVideo.videoWidth);
            const height = Math.max(1, Math.round((width * previewVideo.videoHeight) / previewVideo.videoWidth));

            if (captureCanvas.width !== width || captureCanvas.height !== height) {
                captureCanvas.width = width;
                captureCanvas.height = height;
            }

            try {
                const context = captureCanvas.getContext('2d');
                if (!context) return '';

                context.drawImage(previewVideo, 0, 0, width, height);
                const dataUrl = captureCanvas.toDataURL('image/jpeg', 0.72);
                cacheFrame(key, dataUrl);

                return dataUrl;
            } catch {
                return '';
            }
        };

        const showFrame = (dataUrl, target) => {
            if (!preview || !previewFrame || !dataUrl) return;

            if (previewFrame.getAttribute('src') !== dataUrl) {
                previewFrame.src = dataUrl;
            }

            preview.classList.add('has-frame');
            preview.classList.remove('is-loading');
            lastFrameTime = target;
        };

        // The viewer reuses one <video> for every clip. The preview must follow
        // the current source instead of staying bound to the first frame it saw.
        const syncPreviewSource = () => {
            if (!previewVideo) return;

            const src = videoSrc(video);
            if (!src || previewVideo.dataset.previewSrc === src) return;

            previewVideo.dataset.previewSrc = src;
            previewVideo.src = src;
            frameCache.clear();
            preview.classList.remove('has-frame', 'is-loading');
            previewFrame?.removeAttribute('src');
            lastFrameTime = null;
            pendingTime = null;
            seeking = false;
            activeTarget = null;
            latestTarget = null;
            seekToken += 1;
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

            previewFrame = document.createElement('img');
            previewFrame.className = 'bleep-video-preview__frame';
            previewFrame.alt = '';
            previewFrame.decoding = 'async';

            if (SHOW_PREVIEW_LOADING) {
                spinner = document.createElement('span');
                spinner.className = 'bleep-video-preview__spinner loading loading-spinner loading-xs';
                spinner.setAttribute('aria-hidden', 'true');
            }

            previewTime = document.createElement('span');
            previewTime.className = 'bleep-video-preview__time';

            preview.append(...[previewVideo, previewFrame, spinner, previewTime].filter(Boolean));
            bar.appendChild(preview);

            const flushPendingFrame = () => {
                if (!preview?.classList.contains('is-visible') || seeking || pendingTime === null) return;

                const next = pendingTime;
                pendingTime = null;
                requestFrame(next);
            };

            previewVideo.addEventListener('loadedmetadata', () => {
                if (previewVideo.videoWidth && previewVideo.videoHeight) {
                    preview.style.setProperty('--preview-ratio', `${previewVideo.videoWidth} / ${previewVideo.videoHeight}`);
                }

                // A hover that arrived before metadata was ready held its target
                // back; run it now so the spinner does not wait for another move.
                flushPendingFrame();
            });

            previewVideo.addEventListener('loadeddata', flushPendingFrame);

            previewVideo.addEventListener('seeked', () => {
                // A late event from an aborted seek must not clear the spinner
                // for the seek that is actually in flight.
                if (!seeking) return;

                window.clearTimeout(seekGuard);

                const target = activeTarget;
                const actual = Number(previewVideo.currentTime) || 0;

                // A seek that finished at an older position (after the guard
                // retried) must not capture the wrong frame for the label.
                if (target === null || Math.abs(actual - target) > 0.05) return;

                const src = previewVideo.dataset.previewSrc || videoSrc(video);
                const dataUrl = captureFrame(frameKey(src, target));

                const next = pendingTime;
                pendingTime = null;
                seeking = false;
                activeTarget = null;

                if (!dataUrl && previewVideo.readyState < 2) {
                    if (target === latestTarget) {
                        pendingTime = target;
                        if (SHOW_PREVIEW_LOADING) preview.classList.add('is-loading');
                    } else if (next !== null) {
                        requestFrame(next);
                    }

                    return;
                }

                if (dataUrl && target === latestTarget) {
                    showFrame(dataUrl, target);
                }

                if (next !== null) {
                    requestFrame(next);
                } else if (!preview.classList.contains('has-frame')) {
                    preview.classList.remove('is-loading');
                }
            });

            previewVideo.addEventListener('error', () => {
                seeking = false;
                activeTarget = null;
                pendingTime = null;
                window.clearTimeout(seekGuard);
                preview.classList.remove('has-frame', 'is-loading');
            });

            syncPreviewSource();
        };

        // One seek at a time: pointer movement keeps only the latest target.
        const requestFrame = (target) => {
            if (!previewVideo) return;

            const src = previewVideo.dataset.previewSrc || videoSrc(video);
            const key = frameKey(src, target);
            const cached = frameCache.get(key);

            if (cached) {
                latestTarget = target;
                pendingTime = null;
                showFrame(cached, target);

                return;
            }

            if (seeking) {
                latestTarget = target;
                pendingTime = target;
                if (SHOW_PREVIEW_LOADING) preview.classList.add('is-loading');

                return;
            }

            if (
                lastFrameTime !== null
                && Math.abs(target - lastFrameTime) < 0.001
                && preview.classList.contains('has-frame')
            ) {
                return;
            }

            latestTarget = target;
            activeTarget = target;

            if (previewVideo.readyState < 1) {
                pendingTime = target;
                if (SHOW_PREVIEW_LOADING) preview.classList.add('is-loading');

                return;
            }

            // Hovering the very start asks for the current position; no seek
            // event would fire there, so capture the ready frame directly.
            if (Math.abs((previewVideo.currentTime || 0) - target) < 0.001) {
                if (previewVideo.readyState >= 2) {
                    const dataUrl = captureFrame(key);

                    if (dataUrl) {
                        showFrame(dataUrl, target);
                    } else {
                        preview.classList.remove('is-loading');
                    }

                    return;
                }
            }

            seeking = true;
            if (SHOW_PREVIEW_LOADING) preview.classList.add('is-loading');

            const token = ++seekToken;

            // An aborted seek never fires `seeked`. Without this the spinner
            // stayed up forever once the browser started coalescing seeks.
            // On timeout, drop the stale lock and retry the newest target so a
            // slow range request still lands instead of leaving a blank chip.
            window.clearTimeout(seekGuard);
            seekGuard = window.setTimeout(() => {
                if (token !== seekToken) return;

                seeking = false;
                activeTarget = null;

                const next = pendingTime ?? (preview?.classList.contains('is-visible') ? latestTarget : null);
                pendingTime = null;

                if (next !== null) {
                    requestFrame(next);
                } else {
                    preview?.classList.remove('is-loading');
                }
            }, SEEK_GUARD_MS);

            try {
                previewVideo.currentTime = target;

                // With preload="metadata" the browser may not have fetched a
                // frame at the current position (commonly 0). Assigning the
                // same time is a no-op, so nudge just past it to force data.
                if (previewVideo.readyState < 2 && Math.abs((previewVideo.currentTime || 0) - target) < 0.001) {
                    const span = Number.isFinite(previewVideo.duration) && previewVideo.duration > 0
                        ? previewVideo.duration
                        : target + 0.01;
                    previewVideo.currentTime = Math.min(target + 0.01, Math.max(0, span - 0.001));
                }
            } catch {
                seeking = false;
                activeTarget = null;
                window.clearTimeout(seekGuard);
                preview.classList.remove('is-loading');
            }
        };

        const quantizeTime = (time) => {
            const duration = hasDuration() ? video.duration : 0;
            const maxTime = Math.max(0, duration - 0.05);
            const snapped = Math.round(time / FRAME_STEP) * FRAME_STEP;

            return clamp(snapped, 0, maxTime);
        };

        const fractionAt = (clientX) => {
            const rect = seekEl.getBoundingClientRect();

            return rect.width > 0 ? clamp((clientX - rect.left) / rect.width, 0, 1) : 0;
        };

        // Coalesce pointer movement into one frame request. Without this a
        // drag across the bar issued a seek (and a range request) per event.
        const scheduleFrame = (target) => {
            window.clearTimeout(frameTimer);
            frameTimer = window.setTimeout(() => requestFrame(target), 60);
        };

        const showPreview = (clientX) => {
            if (!hasDuration()) return;

            ensurePreview();
            syncPreviewSource();

            const fraction = fractionAt(clientX);
            const time = fraction * video.duration;
            const target = quantizeTime(time);
            const seekRect = seekEl.getBoundingClientRect();
            const barRect = bar.getBoundingClientRect();
            const half = preview.offsetWidth / 2;
            const center = seekRect.left + fraction * seekRect.width - barRect.left;

            preview.style.left = `${clamp(center, half + 4, barRect.width - half - 4)}px`;
            previewTime.textContent = formatVideoTime(time);
            preview.classList.add('is-visible');

            const src = previewVideo.dataset.previewSrc || videoSrc(video);
            if (frameCache.has(frameKey(src, target))) {
                window.clearTimeout(frameTimer);
                requestFrame(target);
            } else {
                scheduleFrame(target);
            }

            return fraction;
        };

        const hidePreview = () => {
            window.clearTimeout(frameTimer);
            // The in-flight seek may still land; its guard will release the
            // lock. Drop any queued target for the preview we just hid.
            pendingTime = null;
            latestTarget = null;
            preview?.classList.remove('is-visible', 'is-loading');
        };

        // Seeking
        const seekToFraction = (fraction) => {
            if (!hasDuration()) return;

            video.currentTime = fraction * video.duration;
        };

        // Start loading the helper metadata as soon as the pointer reaches the
        // bar so the first requested frame does not also wait for metadata.
        seekEl?.addEventListener('pointerenter', () => {
            if (!hasDuration()) return;

            ensurePreview();
            syncPreviewSource();
        });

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
