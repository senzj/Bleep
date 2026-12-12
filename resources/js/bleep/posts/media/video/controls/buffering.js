// Control: centered spinner while the video is seeking, buffering or loading.
const SHOW_DELAY = 150;

export const buffering = {
    name: 'buffering',

    // Lives over the video, not inside the bar, so it renders no bar markup.
    html: () => '',

    mount({ video, host }) {
        const spinner = document.createElement('div');
        spinner.className = 'bleep-video-buffering';
        spinner.setAttribute('aria-hidden', 'true');
        spinner.innerHTML = '<span class="loading loading-spinner loading-lg"></span>';
        host.appendChild(spinner);

        // The viewer can move the video to a new parent; keep the spinner with it.
        const shell = () => video.parentElement || host;

        let timer = 0;

        const show = () => {
            if (timer || spinner.classList.contains('is-active')) return;

            timer = window.setTimeout(() => {
                timer = 0;

                if (spinner.parentElement !== shell()) shell().appendChild(spinner);

                spinner.classList.add('is-active');
            }, SHOW_DELAY);
        };

        const hide = () => {
            window.clearTimeout(timer);
            timer = 0;
            spinner.classList.remove('is-active');
        };

        const stalled = () =>
            !video.error && !video.ended && (video.seeking || (!video.paused && video.readyState < 3));

        const sync = () => (stalled() ? show() : hide());

        ['waiting', 'seeking', 'play', 'playing', 'seeked', 'canplay', 'canplaythrough',
            'pause', 'ended', 'error', 'emptied', 'abort'].forEach((type) => {
            video.addEventListener(type, sync);
        });
    },
};
