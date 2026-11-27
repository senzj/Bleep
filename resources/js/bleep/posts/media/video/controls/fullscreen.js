// Control: fullscreen button. Also exposes ctx.actions.toggleFullscreen so the
// settings menu can offer the same action without knowing how it works.
import { setControlIcon } from '../utils.js';

export const fullscreen = {
    name: 'fullscreen',

    html: ({ viewer }) => `
        <button type="button" data-video-fullscreen class="btn btn-ghost btn-xs btn-circle shrink-0${viewer ? ' hidden' : ''}" aria-label="Toggle fullscreen">
            <span><i data-lucide="maximize" class="h-4 w-4"></i></span>
        </button>
    `,

    mount(ctx) {
        const { video, host, bar, viewer } = ctx;
        const fullscreenBtn = bar.querySelector('[data-video-fullscreen]');
        const fullscreenIcon = fullscreenBtn?.querySelector('span');

        const isNativeFullscreen = () =>
            document.fullscreenElement === video ||
            document.webkitFullscreenElement === video ||
            video.webkitDisplayingFullscreen === true;

        const syncFullscreen = () => {
            const active = isNativeFullscreen();

            // Videos with custom chrome have no native controls, so lend them
            // back while the video owns the whole screen. Native-controlled
            // players (the media viewer) keep their own bar untouched.
            if (video.dataset.customControls === '1') {
                if (active) {
                    video.setAttribute('controls', '');
                } else {
                    video.removeAttribute('controls');
                }
            }

            fullscreenBtn?.setAttribute('aria-label', active ? 'Exit fullscreen' : 'Toggle fullscreen');
            setControlIcon(fullscreenIcon, active ? 'minimize' : 'maximize');
        };

        const requestFullscreen = () => {
            // The app's expanded viewer is the fullscreen surface for feed
            // media. It keeps the custom chrome, close button and seek controls
            // available on mobile, where native video fullscreen hides the
            // custom UI.
            const tile = !viewer ? host.closest('[data-media-index]') : null;

            if (tile && tile.closest('[data-bleep-media]') && document.getElementById('media-modal')) {
                tile.click();

                return;
            }

            if (isNativeFullscreen()) {
                if (document.fullscreenElement) {
                    document.exitFullscreen?.()?.catch?.(() => {});
                } else if (document.webkitFullscreenElement) {
                    document.webkitExitFullscreen?.();
                } else {
                    video.webkitExitFullscreen?.();
                }

                return;
            }

            if (typeof video.requestFullscreen === 'function') {
                video.requestFullscreen().catch(() => {});
            } else if (typeof video.webkitEnterFullscreen === 'function') {
                video.webkitEnterFullscreen();
            } else {
                host.closest('[data-media-index]')?.requestFullscreen?.().catch?.(() => {});
            }
        };

        ctx.actions.toggleFullscreen = requestFullscreen;

        fullscreenBtn?.addEventListener('click', requestFullscreen);

        document.addEventListener('fullscreenchange', syncFullscreen);
        document.addEventListener('webkitfullscreenchange', syncFullscreen);
        video.addEventListener('webkitbeginfullscreen', syncFullscreen);
        video.addEventListener('webkitendfullscreen', syncFullscreen);
    },
};
