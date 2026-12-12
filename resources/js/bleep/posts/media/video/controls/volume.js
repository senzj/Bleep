// Control: volume, as a TOGGLE (no hover needed, so it works on touch too).
//
// Tapping the speaker button opens a small popover with a mute button, the
// slider and the percentage. Tapping outside, pressing Escape, or opening the
// settings menu closes it. The speaker icon always reflects the current state.
//
// iOS Safari ignores video.volume (the OS owns the level), so there the
// speaker button simply toggles mute and no popover is offered.
import { setControlIcon } from '../utils.js';
import { setStoredVideoVolume } from '../persistence.js';

const isIOS = () =>
    /iPad|iPhone|iPod/.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export const volume = {
    name: 'volume',

    html: () => `
        <div data-video-volume-group class="relative shrink-0">
            <button type="button" data-video-volume-toggle class="btn btn-ghost btn-xs btn-circle"
                    aria-label="Volume" aria-haspopup="true" aria-expanded="false">
                <span data-video-volume-icon class="inline-flex items-center justify-center"><i data-lucide="volume-2" class="h-4 w-4"></i></span>
            </button>
            <div data-video-volume-panel role="group" aria-label="Volume"
                 class="absolute bottom-full right-0 z-20 mb-2 hidden flex min-w-44 items-center gap-2 rounded-xl border border-base-300 bg-base-100 px-3 py-2 text-base-content shadow-lg">
                <button type="button" data-video-mute class="btn btn-ghost btn-xs btn-circle shrink-0" aria-label="Mute video">
                    <span data-video-mute-icon class="inline-flex items-center justify-center"><i data-lucide="volume-2" class="h-4 w-4"></i></span>
                </button>
                <input type="range" data-video-volume min="0" max="100" value="100" step="1"
                       class="bleep-video-volume-slider range range-xs range-primary min-w-0 flex-1 cursor-pointer"
                       aria-label="Video volume">
                <span data-video-volume-label class="w-9 shrink-0 text-right font-mono text-[11px] tabular-nums">100%</span>
            </div>
        </div>
    `,

    mount(ctx) {
        const { video, bar } = ctx;
        const group = bar.querySelector('[data-video-volume-group]');
        const toggleBtn = bar.querySelector('[data-video-volume-toggle]');
        const toggleIcon = bar.querySelector('[data-video-volume-icon]');
        const panel = bar.querySelector('[data-video-volume-panel]');
        const muteBtn = bar.querySelector('[data-video-mute]');
        const muteIcon = bar.querySelector('[data-video-mute-icon]');
        const slider = bar.querySelector('[data-video-volume]');
        const label = bar.querySelector('[data-video-volume-label]');

        const levelLocked = isIOS(); // no slider where the OS owns the level

        if (levelLocked) {
            panel?.remove();
            toggleBtn?.removeAttribute('aria-haspopup');
            toggleBtn?.removeAttribute('aria-expanded');
        }

        // State: the icon and label reflect the current volume, but the slider is only updated when the user drags it. This avoids a "fighting" effect when the OS
        // changes the level (e.g., on iOS) while the user is dragging.
        // Re-rendering an SVG on every slider step made the icon flicker or lag
        // while dragging. Only swap it when the icon actually changes.
        let lastIcon = null;

        const syncUi = (force = false) => {
            const silent = video.muted || video.volume === 0;
            const name = silent ? 'volume-x' : video.volume <= 0.5 ? 'volume-1' : 'volume-2';
            const pct = Math.round((video.muted ? 0 : video.volume) * 100);

            if (force === true || name !== lastIcon) {
                lastIcon = name;
                setControlIcon(toggleIcon, name);
                setControlIcon(muteIcon, name);
            }

            toggleBtn?.setAttribute(
                'aria-label',
                levelLocked ? (silent ? 'Unmute video' : 'Mute video') : `Volume, ${pct}%`
            );
            muteBtn?.setAttribute('aria-label', silent ? 'Unmute video' : 'Mute video');

            if (slider) {
                slider.value = String(pct);
                slider.style.setProperty('--volume', `${pct}%`);
            }
            if (label) label.textContent = `${pct}%`;
        };

        const toggleMute = () => {
            video.muted = !video.muted;

            if (!video.muted && video.volume === 0) {
                video.volume = 1;
            }

            syncUi();
        };

        // Open / close volume panel. The panel is hidden on iOS, where the OS owns the level
        let open = false;

        // Capture phase: the bar stops click/pointerdown from bubbling, so a
        // bubbling listener on document would never hear clicks inside any bar.
        const onOutsidePointer = (event) => {
            if (!group.contains(event.target)) setOpen(false);
        };
        const onKeydown = (event) => {
            if (event.key === 'Escape') setOpen(false);
        };

        function setOpen(next) {
            if (levelLocked || !panel || next === open) return;
            open = next;

            // Only one popup at a time: close settings BEFORE touching
            // is-menu-open, which settings also uses to keep the bar visible.
            if (open) ctx.actions.closeSettings?.();

            panel.classList.toggle('hidden', !open);
            toggleBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
            bar.classList.toggle('is-menu-open', open);

            if (open) {
                syncUi(true); // icons may be stale if the level changed while closed
                document.addEventListener('pointerdown', onOutsidePointer, true);
                document.addEventListener('keydown', onKeydown);
            } else {
                document.removeEventListener('pointerdown', onOutsidePointer, true);
                document.removeEventListener('keydown', onKeydown);
            }
        }

        ctx.actions.closeVolume = () => setOpen(false);

        // A tap opens the slider on every device. A long press is not needed
        // and made the control feel unresponsive on touch screens.
        toggleBtn?.addEventListener('click', () => {
            if (levelLocked) {
                toggleMute();

                return;
            }

            setOpen(!open);
        });

        muteBtn?.addEventListener('click', toggleMute);

        slider?.addEventListener('input', () => {
            const value = Number(slider.value) / 100;
            video.volume = value;
            video.muted = value === 0;
            syncUi();
        });

        video.addEventListener('volumechange', () => syncUi());

        syncUi(true);
        setStoredVideoVolume(video.volume);
    },
};
