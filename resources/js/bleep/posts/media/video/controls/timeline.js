// Control: current time + seek bar + duration.
import { formatVideoTime } from '../utils.js';

export const timeline = {
    name: 'timeline',

    html: () => `
        <span data-video-current class="w-9 shrink-0 text-right font-mono text-[11px] tabular-nums">0:00</span>
        <input type="range" data-video-seek min="0" max="1000" value="0" step="1"
               class="range range-xs range-primary h-1 min-w-0 flex-1 cursor-pointer"
               aria-label="Seek video">
        <span data-video-duration class="w-9 shrink-0 font-mono text-[11px] tabular-nums text-white/70 max-[359px]:hidden">0:00</span>
    `,

    mount({ video, bar }) {
        const currentEl = bar.querySelector('[data-video-current]');
        const durationEl = bar.querySelector('[data-video-duration]');
        const seekEl = bar.querySelector('[data-video-seek]');

        const syncTime = () => {
            const duration = Number.isFinite(video.duration) ? video.duration : 0;
            const current = Number.isFinite(video.currentTime) ? video.currentTime : 0;

            if (currentEl) currentEl.textContent = formatVideoTime(current);
            if (durationEl) durationEl.textContent = formatVideoTime(duration);
            if (seekEl) {
                seekEl.value = duration > 0 ? String(Math.round((current / duration) * 1000)) : '0';
            }
        };

        seekEl?.addEventListener('input', () => {
            if (!Number.isFinite(video.duration) || video.duration <= 0) return;

            video.currentTime = (Number(seekEl.value) / 1000) * video.duration;
        });

        video.addEventListener('loadedmetadata', syncTime);
        video.addEventListener('durationchange', syncTime);
        video.addEventListener('timeupdate', syncTime);
        video.addEventListener('ended', syncTime);

        syncTime();
    },
};
