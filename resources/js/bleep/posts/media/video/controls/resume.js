// Control: resumed-playback choice. When a remembered position is restored the
// video waits paused behind a big "Continue watching" button and a small
// "Play from start" button, so the viewer chooses instead of being dropped
// mid-way or restarted automatically.
import { renderIcons } from '../utils.js';
import { isVideoSourceLoaded, loadVideoSource, videoSrc } from '../source.js';

export const resume = {
    name: 'resume',

    // Renders over the video rather than inside the control bar, so it adds no
    // bar markup.
    html: () => '',

    mount({ video, host }) {
        const choice = document.createElement('div');
        choice.className = 'bleep-video-resume';
        choice.dataset.videoResume = '1';
        choice.innerHTML = `
            <button type="button" data-video-resume-continue class="bleep-video-resume__continue">
                <i data-lucide="play" class="h-4 w-4"></i>
                <span>Continue watching</span>
            </button>
            <button type="button" data-video-resume-restart class="bleep-video-resume__restart">
                Play from start
            </button>
        `;

        host.appendChild(choice);
        renderIcons(choice);

        const continueBtn = choice.querySelector('[data-video-resume-continue]');
        const restartBtn = choice.querySelector('[data-video-resume-restart]');

        // The media viewer can move this video into its own stage, so resolve
        // the current shell on demand like the other overlays do.
        const shell = () => video.parentElement || host;

        // A source change should hide a stale prompt, but the same source
        // reloading (viewer handoff / lazy load) must not dismiss the choice.
        let shownSrc = '';

        const hide = () => {
            choice.classList.remove('is-visible');
            delete video.dataset.resumeChoice;
            shownSrc = '';
        };

        const show = () => {
            const target = shell();

            if (choice.parentElement !== target) {
                target.appendChild(choice);
            }

            choice.classList.add('is-visible');
            video.dataset.resumeChoice = '1';
            shownSrc = videoSrc(video);
        };

        const startPlayback = ({ fromStart = false } = {}) => {
            hide();

            if (fromStart) {
                try {
                    video.currentTime = 0;
                } catch {
                    /* no-op */
                }
            }

            if (!isVideoSourceLoaded(video)) {
                loadVideoSource(video);
            }

            video.play().catch(() => {});
        };

        [continueBtn, restartBtn].forEach((button) => {
            ['click', 'pointerdown', 'dblclick'].forEach((type) => {
                button?.addEventListener(type, (event) => event.stopPropagation());
            });
        });

        // Touch browsers can swallow a click when the video surface is also
        // handling pointer gestures. Act on pointerup as well, then ignore the
        // click that follows so one tap cannot start playback twice.
        let lastPointerActivation = 0;

        const activate = (handler) => (event) => {
            if (event.type === 'pointerup' && event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            const now = Date.now();

            if (event.type === 'click' && now - lastPointerActivation < 600) {
                return;
            }

            if (event.type === 'pointerup') {
                lastPointerActivation = now;
            }

            handler();
        };

        const continuePlayback = activate(() => startPlayback());
        const restartPlayback = activate(() => startPlayback({ fromStart: true }));

        continueBtn?.addEventListener('pointerup', continuePlayback);
        restartBtn?.addEventListener('pointerup', restartPlayback);
        continueBtn?.addEventListener('click', continuePlayback);
        restartBtn?.addEventListener('click', restartPlayback);

        video.addEventListener('bleep:video-position-restored', () => {
            show();

            // Autoplay must wait for the choice instead of playing on from the
            // restored position behind the prompt.
            if (!video.paused) {
                video.dataset.policyPause = '1';
                video.pause();
            }
        });

        video.addEventListener('play', () => {
            // Autoplay can race the restore event on mobile. Keep the prompt
            // in front until the viewer actually chooses.
            if (video.dataset.resumeChoice === '1') {
                video.dataset.policyPause = '1';
                video.pause();

                return;
            }

            hide();
        });

        video.addEventListener('loadstart', () => {
            if (choice.classList.contains('is-visible') && videoSrc(video) === shownSrc) {
                return;
            }

            hide();
        });
    },
};
