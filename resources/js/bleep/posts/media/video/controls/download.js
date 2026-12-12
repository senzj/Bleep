// Control: download button.
//
// Media downloads are opt-in, so the button stays hidden for guests and for
// members who left "Allow media downloads" off. The global download installer
// handles the click and streams the file; this control only keeps the link
// pointed at the source the queue eventually attaches.
export const download = {
    name: 'download',

    html: () => `
        <a data-video-download-control data-media-download
           class="btn btn-ghost btn-xs btn-circle shrink-0 hidden"
           aria-label="Download video" download>
            <span><i data-lucide="download" class="h-4 w-4"></i></span>
        </a>
    `,

    mount(ctx) {
        const { video, host, bar } = ctx;
        const link = bar.querySelector('[data-video-download-control]');
        if (!link) return;

        const sourceUrl = () => {
            const source = video.querySelector('source');

            return video.currentSrc || video.getAttribute('src') || source?.src || source?.dataset?.src || '';
        };

        const fileName = () => {
            const wrapper = host.closest('[data-media-alt]');
            const alt = wrapper?.getAttribute('data-media-alt') || video.getAttribute('data-media-alt') || '';
            const url = sourceUrl();
            const path = url.split('?')[0].split('/').pop() || 'video';

            if (alt) return alt;

            try {
                return decodeURIComponent(path);
            } catch {
                return path;
            }
        };

        const isAllowed = (value) => {
            if (typeof value === 'boolean') return value;
            if (value === '1' || value === '0') return value === '1';

            return document.body.dataset.mediaDownloads === '1';
        };

        const sync = (value) => {
            const allowed = isAllowed(value);
            const url = sourceUrl();

            link.classList.toggle('hidden', !allowed || !url);

            if (allowed && url) {
                link.href = url;
                link.setAttribute('download', fileName());
            }
        };

        // The single-video queue attaches the source after this control mounts.
        video.addEventListener('loadedmetadata', sync);
        video.addEventListener('loadeddata', sync);
        window.addEventListener('preference:updated', (event) => {
            if (event.detail?.key === 'media_downloads') sync(event.detail.value);
        });

        sync();
    },
};
