// Control: settings button + popup menu (speed, loop, download, PiP, fullscreen).
// The fullscreen entry calls ctx.actions.toggleFullscreen, supplied by
// fullscreen.js, so this file never needs to know how fullscreen works.

const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 2];

const formatSpeed = (rate) => `${Number(rate).toString().replace(/\.0+$/, '')}\u00d7`;

export const settings = {
    name: 'settings',

    html: ({ viewer }) => `
        <button type="button" data-video-settings class="btn btn-ghost btn-xs btn-circle shrink-0"
                aria-label="Video settings" aria-haspopup="menu" aria-expanded="false">
            <span><i data-lucide="settings" class="h-4 w-4"></i></span>
        </button>
        <div data-video-menu class="bleep-video-menu hidden" role="menu">
            <button type="button" data-video-speed-toggle class="bleep-video-menu__item"
                    role="menuitem" aria-haspopup="true" aria-expanded="false">
                <i data-lucide="clock" class="h-4 w-4"></i>
                <span>Playback speed</span>
                <span data-video-speed-value class="bleep-video-menu__value">1&times;</span>
                <i data-lucide="chevron-down" class="bleep-video-menu__chevron h-4 w-4"></i>
            </button>

            <div data-video-speeds class="bleep-video-menu__speeds hidden" role="group" aria-label="Playback speed">
                ${SPEEDS.map((s) => `<button type="button" data-video-speed="${s}" class="bleep-video-menu__speed" role="menuitemradio" aria-checked="false">${s}&times;</button>`).join('')}
            </div>

            <div class="bleep-video-menu__divider"></div>
            <button type="button" data-video-loop class="bleep-video-menu__item" role="menuitemcheckbox" aria-checked="false">
                <i data-lucide="repeat" class="h-4 w-4"></i>
                <span>Loop video</span>
                <i data-lucide="check" class="bleep-video-menu__check hidden h-4 w-4"></i>
            </button>

            <button type="button" data-video-autoplay class="bleep-video-menu__item hidden" role="menuitemcheckbox" aria-checked="false">
                <i data-lucide="play" class="h-4 w-4"></i>
                <span>Autoplay videos</span>
                <i data-lucide="check" class="bleep-video-menu__check hidden h-4 w-4"></i>
            </button>

            <a data-video-download data-media-download class="bleep-video-menu__item hidden" role="menuitem" download>
                <i data-lucide="download" class="h-4 w-4"></i>
                <span>Download</span>
            </a>

            <button type="button" data-video-pip class="bleep-video-menu__item" role="menuitem">
                <i data-lucide="picture-in-picture" class="h-4 w-4"></i>
                <span>Picture in picture</span>
            </button>

            <button type="button" data-video-fullscreen-menu class="bleep-video-menu__item${viewer ? ' hidden' : ''}" role="menuitem">
                <i data-lucide="maximize" class="h-4 w-4"></i>
                <span>Fullscreen</span>
            </button>
        </div>
    `,

    mount(ctx) {
        const { video, host, bar } = ctx;
        const settingsBtn = bar.querySelector('[data-video-settings]');
        const menu = bar.querySelector('[data-video-menu]');
        const speedToggle = menu?.querySelector('[data-video-speed-toggle]');
        const speedsPanel = menu?.querySelector('[data-video-speeds]');
        const speedValue = menu?.querySelector('[data-video-speed-value]');
        const speedButtons = menu?.querySelectorAll('[data-video-speed]') ?? [];
        const loopBtn = menu?.querySelector('[data-video-loop]');
        const loopCheck = loopBtn?.querySelector('.bleep-video-menu__check');
        const downloadLink = menu?.querySelector('[data-video-download]');
        const pipBtn = menu?.querySelector('[data-video-pip]');
        const fullscreenMenuBtn = menu?.querySelector('[data-video-fullscreen-menu]');
        const autoplayBtn = menu?.querySelector('[data-video-autoplay]');
        const autoplayCheck = autoplayBtn?.querySelector('.bleep-video-menu__check');

        // The speed list is a drawer that opens under its row, so the main menu
        // stays short enough for small inline players.
        const setSpeedOpen = (open) => {
            if (!speedsPanel) return;

            speedsPanel.classList.toggle('hidden', !open);
            speedToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        const syncSpeed = () => {
            const rate = Number(video.playbackRate) || 1;

            speedButtons.forEach((button) => {
                const active = Math.abs(Number(button.dataset.videoSpeed) - rate) < 0.01;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-checked', active ? 'true' : 'false');
            });

            if (speedValue) speedValue.textContent = formatSpeed(rate);
        };

        const syncLoop = () => {
            loopBtn?.setAttribute('aria-checked', video.loop ? 'true' : 'false');
            loopBtn?.classList.toggle('is-active', video.loop);
            loopCheck?.classList.toggle('hidden', !video.loop);
        };

        const syncDownload = () => {
            if (!downloadLink) return;

            const allowed = document.body.dataset.mediaDownloads === '1';
            const source = video.querySelector('source');
            const url = video.currentSrc || source?.src || source?.dataset?.src || '';
            const wrapper = host.closest('[data-media-alt]');
            const alt = wrapper?.getAttribute('data-media-alt') || video.getAttribute('data-media-alt') || '';
            const name = alt || decodeURIComponent(url.split('/').pop() || 'video');

            downloadLink.classList.toggle('hidden', !allowed || !url);
            if (allowed && url) {
                downloadLink.href = url;
                downloadLink.setAttribute('download', name);
            }
        };

        const syncPip = () => {
            if (!pipBtn) return;

            const active = document.pictureInPictureElement === video;
            pipBtn.classList.toggle('is-active', active);
            pipBtn.querySelector('span')?.replaceChildren(
                document.createTextNode(active ? 'Exit picture in picture' : 'Picture in picture')
            );
        };

        const syncSettingsMenu = () => {
            syncSpeed();
            syncLoop();
            syncAutoplay();
            syncDownload();
            syncPip();
        };

        const autoplayOn = () => document.body.dataset.autoplayVideos !== '0';

        const syncAutoplay = () => {
            if (!autoplayBtn) return;

            const on = autoplayOn();

            // Saved to the account, so it is only offered to signed-in users.
            autoplayBtn.classList.toggle('hidden', document.body.dataset.authenticated !== '1');
            autoplayBtn.setAttribute('aria-checked', on ? 'true' : 'false');
            autoplayBtn.classList.toggle('is-active', on);
            autoplayCheck?.classList.toggle('hidden', !on);
        };

        const toggleSettings = (open = menu?.classList.contains('hidden')) => {
            if (!menu) return;

            // Only one popup at a time. Close the volume popover BEFORE touching
            // is-menu-open, which both popups use to keep the bar visible.
            if (open) ctx.actions.closeVolume?.();

            menu.classList.toggle('hidden', !open);
            settingsBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
            bar.classList.toggle('is-menu-open', open);

            if (open) {
                setSpeedOpen(false);
                syncSettingsMenu();
            }
        };

        // Lets other controls (volume) close this menu without importing us.
        ctx.actions.closeSettings = () => toggleSettings(false);

        settingsBtn?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            toggleSettings();
        });

        speedToggle?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            setSpeedOpen(speedsPanel?.classList.contains('hidden'));
        });

        speedButtons.forEach((button) => {
            button.addEventListener('click', () => {
                video.playbackRate = Number(button.dataset.videoSpeed) || 1;
                syncSpeed();
                setSpeedOpen(false);
            });
        });

        loopBtn?.addEventListener('click', () => {
                    video.loop = !video.loop;
                    syncLoop();
                });

                autoplayBtn?.addEventListener('click', async () => {
            const next = !autoplayOn();

            document.body.dataset.autoplayVideos = next ? '1' : '0';
            syncAutoplay();

            try {
                const response = await fetch('/api/preferences/update', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ key: 'autoplay_videos', value: next }),
                });

                if (!(await response.json()).success) throw new Error('rejected');

                window.dispatchEvent(new CustomEvent('preference:updated', {
                    detail: { key: 'autoplay_videos', value: next },
                }));
            } catch {
                document.body.dataset.autoplayVideos = next ? '0' : '1'; // revert
                syncAutoplay();
            }
        });

        // Keep the check mark right if the setting changes elsewhere.
        window.addEventListener('preference:updated', (event) => {
            if (event.detail?.key === 'autoplay_videos') syncAutoplay();
        });

        pipBtn?.addEventListener('click', () => {
            if (document.pictureInPictureElement === video) {
                document.exitPictureInPicture?.()?.catch?.(() => {});
                return;
            }

            video.requestPictureInPicture?.()?.catch?.(() => {});
        });

        fullscreenMenuBtn?.addEventListener('click', () => {
            toggleSettings(false);
            ctx.actions.toggleFullscreen?.();
        });

        video.addEventListener('enterpictureinpicture', syncPip);
        video.addEventListener('leavepictureinpicture', syncPip);
        video.addEventListener('ratechange', syncSpeed);

        syncSettingsMenu();
    },
};

// ── Global menu dismissal (install once, from the entry file) ───────────────

const closeVideoMenus = () => {
    document.querySelectorAll('.bleep-video-menu:not(.hidden)').forEach((menu) => {
        const bar = menu.closest('[data-video-controls]');

        menu.classList.add('hidden');
        bar?.classList.remove('is-menu-open');
        bar?.querySelector('[data-video-settings]')?.setAttribute('aria-expanded', 'false');
    });
};

let dismissalInstalled = false;

export function installMenuDismissal() {
    if (dismissalInstalled) return;
    dismissalInstalled = true;

    document.addEventListener('click', (event) => {
        if (event.target.closest?.('[data-video-controls]')) {
            return;
        }

        closeVideoMenus();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeVideoMenus();
        }
    });
}
