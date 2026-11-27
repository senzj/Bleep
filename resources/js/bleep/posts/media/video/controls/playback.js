// Control: play / pause button.
import { setControlIcon } from '../utils.js';
import { isVideoSourceLoaded, loadVideoSource } from '../source.js';

export const playback = {
    name: 'playback',

    html: () => `
        <button type="button" data-video-play class="btn btn-ghost btn-xs btn-circle shrink-0" aria-label="Play video">
            <span data-video-play-icon><i data-lucide="play" class="h-4 w-4"></i></span>
        </button>
    `,

    mount({ video, bar }) {
        const playBtn = bar.querySelector('[data-video-play]');
        const playIcon = bar.querySelector('[data-video-play-icon]');

        const syncPlayIcon = () => {
            setControlIcon(playIcon, video.paused ? 'play' : 'pause');
            playBtn?.setAttribute('aria-label', video.paused ? 'Play video' : 'Pause video');
        };

        playBtn?.addEventListener('click', () => {
            if (!video.paused) {
                video.pause();

                return;
            }

            if (video.ended) video.currentTime = 0;

            // Load the source inside the tap handler. Deferring either step to
            // `loadedmetadata` loses the mobile user activation and the play
            // promise is rejected, which is why inline videos would not start
            // on phones even though desktop worked.
            if (!isVideoSourceLoaded(video)) {
                loadVideoSource(video);
            }

            video.play().catch(() => syncPlayIcon());
        });

        video.addEventListener('play', syncPlayIcon);
        video.addEventListener('pause', syncPlayIcon);
        video.addEventListener('ended', syncPlayIcon);

        syncPlayIcon();
    },
};
