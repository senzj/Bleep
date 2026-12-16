// Control: fullscreen button. Also exposes ctx.actions.toggleFullscreen so the
// settings menu can offer the same action without knowing how it works.
import { setControlIcon } from '../utils.js';

export const fullscreen = {
    name: 'fullscreen',

    html: ({ viewer }) => `
        <button type="button" data-video-fullscreen class="btn btn-ghost btn-xs btn-circle shrink-0" aria-label="Toggle fullscreen">
            <span><i data-lucide="maximize" class="h-4 w-4"></i></span>
        </button>
    `,

    mount(ctx) {
        const { video, host, bar } = ctx;
        const fullscreenBtn = bar.querySelector('[data-video-fullscreen]');
        const fullscreenIcon = fullscreenBtn?.querySelector('span');

        // iOS only fullscreens a <video> element, and that native player is what
        // gives the OS rotation. Everywhere else the player container goes
        // fullscreen so the custom control bar stays reachable.
        const isIOS = () => /iP(hone|ad|od)/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

        // Live parent: the viewer may move this video into its own stage, and
        // fullscreening a stale feed wrapper would show an empty black box.
        const fullscreenTarget = () => video.parentElement || host;

        const videoOwnsScreen = () => document.fullscreenElement === video
            || document.webkitFullscreenElement === video
            || video.webkitDisplayingFullscreen === true;

        const isNativeFullscreen = () => {
            const target = fullscreenTarget();

            return document.fullscreenElement === target
                || document.webkitFullscreenElement === target
                || videoOwnsScreen();
        };

        const syncFullscreen = () => {
            const active = isNativeFullscreen();

            // The custom bar covers playback while the container is fullscreen.
            // Only lend the native controls when the video itself owns the
            // screen (the iOS path), where the custom bar is not rendered.
            if (video.dataset.customControls === '1') {
                if (videoOwnsScreen()) {
                    video.setAttribute('controls', '');
                } else {
                    video.removeAttribute('controls');
                }
            }

            if (active && !videoOwnsScreen() && document.activeElement !== video && !video.classList.contains('hidden')) {
                video.focus?.({ preventScroll: true });
            }

            fullscreenBtn?.setAttribute('aria-label', active ? 'Exit fullscreen' : 'Toggle fullscreen');
            setControlIcon(fullscreenIcon, active ? 'minimize' : 'maximize');
        };

        const exitFullscreen = () => {
            if (document.fullscreenElement) {
                document.exitFullscreen?.()?.catch?.(() => {});
            } else if (document.webkitFullscreenElement) {
                document.webkitExitFullscreen?.();
            } else {
                video.webkitExitFullscreen?.();
            }
        };

        const requestFullscreen = () => {
            if (isNativeFullscreen()) {
                exitFullscreen();

                return;
            }

            if (isIOS() && typeof video.webkitEnterFullscreen === 'function') {
                video.webkitEnterFullscreen();

                return;
            }

            const target = fullscreenTarget();

            const enter = () => {
                if (typeof target.requestFullscreen === 'function') {
                    return target.requestFullscreen();
                }

                if (typeof target.webkitRequestFullscreen === 'function') {
                    return Promise.resolve(target.webkitRequestFullscreen());
                }

                return Promise.reject(new Error('Fullscreen is not supported'));
            };

            enter().catch(() => {
                video.webkitEnterFullscreen?.();
            });
        };

        ctx.actions.toggleFullscreen = requestFullscreen;

        fullscreenBtn?.addEventListener('click', requestFullscreen);

        document.addEventListener('fullscreenchange', syncFullscreen);
        document.addEventListener('webkitfullscreenchange', syncFullscreen);
        video.addEventListener('webkitbeginfullscreen', syncFullscreen);
        video.addEventListener('webkitendfullscreen', syncFullscreen);
    },
};
