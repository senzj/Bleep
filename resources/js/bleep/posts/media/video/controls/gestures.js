// Control: touch/mouse gestures on the video surface.
//
// Double-tap seeks with a stacking burst, a press-and-hold fast-forwards (and
// can be ramped by sliding down), and the arrow keys mirror both behaviours.
// The feedback is a small text chip anchored over the seek thumb so it reads as
// "this is where the playhead is", not a screen-centre toast.
// The inline feed tiles keep `pointer-events-none`, so this only runs where the
// video actually receives input (the media viewer and players).

import { maxRateForDuration } from '../rates.js';

const DOUBLE_TAP_MS = 300;
const HOLD_MS = 450;
const MOVE_TOLERANCE = 12;
const BURST_WINDOW_MS = 900;
const MAX_BURST_SECONDS = 30;
const RAMP_STEP = 0.5;
const RAMP_PX = 40;
const HOLD_BASE_RATE = 1.5;
const KEY_TARGETS = new Set(['INPUT', 'SELECT', 'TEXTAREA']);

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

export const gestures = {
    name: 'gestures',

    html: () => '',

    mount({ video, host }) {
        if (video.hasAttribute('data-native-controls')) return;

        let lastTap = 0;
        let lastTapX = 0;
        let lastTapY = 0;
        let startX = 0;
        let startY = 0;
        let holdStartY = 0;
        let holdTimer = 0;
        let rewindTimer = 0;
        let holding = false;
        let pressHadHold = false;
        let holdDirection = 1;
        let previousRate = 1;
        let rampedRate = HOLD_BASE_RATE;
        let feedback = null;
        let feedbackTimer = 0;
        let tapTimer = 0;
        let holdHint = null;

        // Resetting the burst when the direction changes keeps a left/right
        // rhythm from spending the whole 30 s budget in one go.
        let burstTotal = 0;
        let burstAt = 0;
        let burstDirection = 0;

        const skipStep = () => clamp(Number(document.body.dataset.videoSkipSeconds) || 10, 5, 30);

        // The media viewer can adopt this element and move it to a new parent,
        // so resolve the shell on demand instead of capturing it once.
        const shell = () => video.parentElement || host;

        const attachOverlay = (element) => {
            const target = shell();
            if (element.parentElement !== target) target.appendChild(element);
        };

        // Duration decides the ceiling: <10m caps at 2x, 10-30m at 3x,
        // 30-60m at 3.5x and an hour or more at 4x.
        const durationCeiling = () => maxRateForDuration(video.duration);

        // The saved preference may lower the ceiling but never raise it.
        const holdCeiling = () => {
            const ceiling = durationCeiling();
            const saved = Number(document.body.dataset.videoHoldSpeed) || ceiling;

            return clamp(Math.min(saved, ceiling), HOLD_BASE_RATE, ceiling);
        };

        // Anchor the feedback to the seek thumb instead of the centre of the
        // video. The chip follows the playhead while a hold fast-forwards.
        const positionFeedback = () => {
            if (!feedback) return;

            const seekEl = shell().querySelector('[data-video-seek]');
            if (!seekEl) return;

            const hostRect = shell().getBoundingClientRect();
            const seekRect = seekEl.getBoundingClientRect();
            if (!hostRect.width || !seekRect.width) return;

            const duration = Number.isFinite(video.duration) ? video.duration : 0;
            const fraction = duration > 0 ? clamp(video.currentTime / duration, 0, 1) : 0;
            const center = seekRect.left - hostRect.left + fraction * seekRect.width;
            const bottom = hostRect.bottom - seekRect.top + 8;

            feedback.style.left = `${clamp(center, 34, hostRect.width - 34)}px`;
            feedback.style.bottom = `${bottom}px`;
            seekEl.classList.add('is-gesture');
        };

        const showIndicator = (label) => {
            if (!feedback) {
                feedback = document.createElement('div');
                feedback.className = 'bleep-video-gesture-feedback';
                feedback.setAttribute('aria-hidden', 'true');
            }

            // The viewer can adopt this player into a new stage, so re-anchor
            // the chip to the current shell on every show.
            attachOverlay(feedback);

            // Text only: an icon made the old chip too large over the video.
            feedback.innerHTML = `<span class="bleep-video-gesture-indicator">${label}</span>`;
            feedback.classList.add('is-visible');
            positionFeedback();

            // A hold keeps the chip up for as long as the finger is down; a
            // tap/skip chip fades on its own.
            window.clearTimeout(feedbackTimer);
            if (holding) return;

            feedbackTimer = window.setTimeout(() => {
                feedback.classList.remove('is-visible');
                shell().querySelector('[data-video-seek]')?.classList.remove('is-gesture');
            }, 900);
        };

        const showSkip = (direction, seconds) => {
            const label = `${direction > 0 ? '+' : '-'}${Math.round(seconds)}`;
            showIndicator(label);
        };

        const showHold = (rate) => {
            showIndicator(`\u00d7${rate}`);
        };

        const showHoldHint = () => {
            if (!holdHint) {
                holdHint = document.createElement('div');
                holdHint.className = 'bleep-video-hold-hint';
                holdHint.setAttribute('aria-hidden', 'true');
                holdHint.innerHTML = `
                    <i data-lucide="chevron-down" class="h-3.5 w-3.5"></i>
                    <span>Drag down for faster speed</span>
                    <i data-lucide="chevron-down" class="h-3.5 w-3.5"></i>
                `;
                attachOverlay(holdHint);
                window.createLucideIcons?.(holdHint);
            }

            attachOverlay(holdHint);
            holdHint.classList.add('is-visible');
        };

        const hideHoldHint = () => {
            holdHint?.classList.remove('is-visible');
        };

        const applyHoldRate = () => {
            window.clearInterval(rewindTimer);

            if (holdDirection < 0) {
                rewindTimer = window.setInterval(() => {
                    if (!Number.isFinite(video.duration) || video.duration <= 0) return;
                    video.currentTime = clamp(video.currentTime - rampedRate * 0.1, 0, video.duration);
                }, 100);
                return;
            }

            video.playbackRate = rampedRate;
        };

        const onVisibilityChange = () => {
            if (document.hidden) endHold();
        };

        const startHold = (direction = 1) => {
            if (holding) return;

            window.clearTimeout(tapTimer);
            tapTimer = 0;
            holding = true;
            pressHadHold = true;
            holdDirection = direction;
            previousRate = video.playbackRate || 1;
            rampedRate = HOLD_BASE_RATE;
            video.style.touchAction = 'none';
            applyHoldRate();
            showHold(rampedRate);
            showHoldHint();

            // Release anywhere, not only on the video surface. Without this a
            // pointer that left the player could leave the boosted rate on.
            window.addEventListener('pointerup', endHold, true);
            window.addEventListener('pointercancel', endHold, true);
            window.addEventListener('blur', endHold);
            document.addEventListener('visibilitychange', onVisibilityChange);
        };

        const endHold = () => {
            window.clearTimeout(holdTimer);
            holdTimer = 0;

            window.removeEventListener('pointerup', endHold, true);
            window.removeEventListener('pointercancel', endHold, true);
            window.removeEventListener('blur', endHold);
            document.removeEventListener('visibilitychange', onVisibilityChange);

            hideHoldHint();

            if (!holding) return;

            holding = false;
            window.clearInterval(rewindTimer);
            rewindTimer = 0;
            video.playbackRate = Number.isFinite(previousRate) && previousRate > 0 ? previousRate : 1;
            video.style.touchAction = '';

            // The chip stayed visible for the whole hold; fade it now.
            if (feedback) {
                window.clearTimeout(feedbackTimer);
                feedbackTimer = window.setTimeout(() => {
                    feedback.classList.remove('is-visible');
                    shell().querySelector('[data-video-seek]')?.classList.remove('is-gesture');
                }, 250);
            }
        };

        const togglePlayback = () => {
            if (video.paused) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        };

        const skipBy = (forward) => {
            if (!Number.isFinite(video.duration) || video.duration <= 0) return;

            const step = skipStep();
            const now = Date.now();
            const direction = forward ? 1 : -1;

            if (now - burstAt > BURST_WINDOW_MS || direction !== burstDirection) {
                burstTotal = 0;
                burstDirection = direction;
            }

            const remaining = MAX_BURST_SECONDS - burstTotal;
            if (remaining <= 0) return;

            const jump = Math.min(step, remaining);
            burstTotal += jump;
            burstAt = now;

            video.currentTime = clamp(video.currentTime + direction * jump, 0, video.duration);
            showSkip(direction, jump);
        };

        // A long-press hold on a touch screen would otherwise open the native
        // context menu and cancel the gesture mid-hold.
        video.addEventListener('contextmenu', (event) => {
            if (holding || pressHadHold) {
                event.preventDefault();
            }
        });

        video.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button !== 0) return;

            video.focus?.({ preventScroll: true });
            startX = event.clientX;
            startY = event.clientY;

            // The second press of a double tap must not also toggle playback
            // when the first tap's 300ms window expires.
            if (lastTap && Date.now() - lastTap < DOUBLE_TAP_MS) {
                window.clearTimeout(tapTimer);
                tapTimer = 0;
            }

            window.clearTimeout(holdTimer);
            pressHadHold = false;
            holdTimer = window.setTimeout(() => {
                if (video.paused) return;

                holdStartY = startY;
                startHold(1);
            }, HOLD_MS);
        });

        video.addEventListener('pointermove', (event) => {
            if (holding) {
                if (Math.abs(event.clientX - startX) > MOVE_TOLERANCE) {
                    endHold();
                    return;
                }

                // Sliding down speeds up, sliding back up slows down again.
                // The delta is signed so the rate follows the finger both ways,
                // instead of only ever ramping upward.
                const steps = Math.round((event.clientY - holdStartY) / RAMP_PX);
                const nextRate = clamp(
                    HOLD_BASE_RATE + steps * RAMP_STEP,
                    HOLD_BASE_RATE,
                    holdCeiling(),
                );

                if (nextRate !== rampedRate) {
                    rampedRate = nextRate;
                    applyHoldRate();
                    showHold(rampedRate);
                }

                return;
            }

            if (!holdTimer) return;

            // Vertical movement before the hold is ignored so the person can
            // slide down to ramp once the hold fires. Horizontal movement means
            // they are swiping, not holding.
            if (Math.abs(event.clientX - startX) > MOVE_TOLERANCE) {
                endHold();
                lastTap = 0;
            }
        });

        const finish = (event) => {
            const wasHolding = pressHadHold;

            endHold();

            // A held press is a fast-forward, not half of a double-tap.
            if (wasHolding) {
                pressHadHold = false;
                lastTap = 0;

                return;
            }

            const now = Date.now();
            const x = event.clientX;
            const y = event.clientY;
            const isDouble = now - lastTap < DOUBLE_TAP_MS
                && Math.abs(x - lastTapX) < 60
                && Math.abs(y - lastTapY) < 60;

            if (!isDouble) {
                lastTap = now;
                lastTapX = x;
                lastTapY = y;

                // Wait out the double-tap window before toggling play/pause so
                // a seek gesture never flashes playback on and off.
                window.clearTimeout(tapTimer);
                tapTimer = window.setTimeout(() => {
                    tapTimer = 0;
                    if (!holding) togglePlayback();
                }, DOUBLE_TAP_MS);

                return;
            }

            window.clearTimeout(tapTimer);
            tapTimer = 0;
            lastTap = 0;

            const rect = video.getBoundingClientRect();
            skipBy(x >= rect.left + rect.width / 2);
        };

        video.addEventListener('pointerup', finish);
        video.addEventListener('pointercancel', () => {
            endHold();
            pressHadHold = false;
            lastTap = 0;
        });
        video.addEventListener('pointerleave', endHold);

        // Keep the chip over the moving thumb while a hold fast-forwards.
        video.addEventListener('timeupdate', () => {
            if (feedback?.classList.contains('is-visible')) positionFeedback();
        });

        // The player keeps keyboard focus on the fullscreen element, and the
        // fullscreen button sits in the same bar, so listen on the document
        // rather than only on the video. Otherwise shortcuts silently stop
        // once a control button has focus in fullscreen.
        const isKeyboardShortcutContext = (event) => {
            const target = event.target;

            if (KEY_TARGETS.has(target?.tagName) || target?.isContentEditable) return false;
            if (video.classList.contains('hidden')) return false;
            if (target === video) return true;

            const currentShell = shell();
            const fullscreenActive = document.fullscreenElement === currentShell
                || document.webkitFullscreenElement === currentShell
                || document.fullscreenElement === video
                || document.webkitFullscreenElement === video
                || video.webkitDisplayingFullscreen === true;

            if (!fullscreenActive) return false;

            return Boolean(
                !target
                || target === document.body
                || target === document.documentElement
                || currentShell?.contains(target),
            );
        };

        const onKeyDown = (event) => {
            if (!isKeyboardShortcutContext(event)) return;

            if (event.key === ' ' || event.code === 'Space') {
                if (KEY_TARGETS.has(event.target?.tagName)) return;
                if (event.target !== video && event.target?.closest?.('button, a')) return;

                event.preventDefault();
                if (event.repeat || holding || holdTimer) return;

                togglePlayback();

                return;
            }

            const isArrow = event.key === 'ArrowLeft' || event.key === 'ArrowRight';
            if (!isArrow) return;
            if (KEY_TARGETS.has(event.target?.tagName)) return;

            event.preventDefault();
            if (event.repeat || holding || holdTimer) return;

            const forward = event.key === 'ArrowRight';
            holdTimer = window.setTimeout(() => startHold(forward ? 1 : -1), HOLD_MS);
        };

        const onKeyUp = (event) => {
            const isArrow = event.key === 'ArrowLeft' || event.key === 'ArrowRight';
            if (!isArrow) return;
            if (KEY_TARGETS.has(event.target?.tagName) || event.target?.isContentEditable) return;
            if (!holding && !holdTimer && !isKeyboardShortcutContext(event)) return;

            event.preventDefault();
            const forward = event.key === 'ArrowRight';

            if (holding) {
                endHold();
                pressHadHold = false;

                return;
            }

            window.clearTimeout(holdTimer);
            holdTimer = 0;
            skipBy(forward);
        };

        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('keyup', onKeyUp);
    },
};
