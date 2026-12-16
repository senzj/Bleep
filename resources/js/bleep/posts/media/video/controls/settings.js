// Control: settings button + popup menu (speed, skip step, loop, download, PiP).
// The fullscreen action lives in its own control; this menu deliberately omits
// it so the short inline menu never scrolls.

import { maxRateForDuration } from '../rates.js';

// Filenames can arrive percent-encoded; a malformed escape must not take the
// whole control down.
const decodeName = (value) => {
    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
};

const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 2, 2.5, 3, 3.5, 4];
const SKIP_STEPS = [5, 10, 15, 30];

// Guests have no account row, so their choices live in the browser.
export const GUEST_AUTOPLAY_STORAGE_KEY = 'bleep:autoplay-videos';
export const GUEST_SKIP_STORAGE_KEY = 'bleep:video-skip-seconds';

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

            <button type="button" data-video-skip-toggle class="bleep-video-menu__item"
                    role="menuitem" aria-haspopup="true" aria-expanded="false">
                <i data-lucide="fast-forward" class="h-4 w-4"></i>
                <span>Skip step</span>
                <span data-video-skip-value class="bleep-video-menu__value">10s</span>
                <i data-lucide="chevron-down" class="bleep-video-menu__chevron h-4 w-4"></i>
            </button>

            <div data-video-skips class="bleep-video-menu__speeds hidden" role="group" aria-label="Skip step">
                ${SKIP_STEPS.map((s) => `<button type="button" data-video-skip="${s}" class="bleep-video-menu__speed" role="menuitemradio" aria-checked="false">${s}s</button>`).join('')}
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
        const skipToggle = menu?.querySelector('[data-video-skip-toggle]');
        const skipsPanel = menu?.querySelector('[data-video-skips]');
        const skipValue = menu?.querySelector('[data-video-skip-value]');
        const skipButtons = menu?.querySelectorAll('[data-video-skip]') ?? [];
        const loopBtn = menu?.querySelector('[data-video-loop]');
        const loopCheck = loopBtn?.querySelector('.bleep-video-menu__check');
        const downloadLink = menu?.querySelector('[data-video-download]');
        const pipBtn = menu?.querySelector('[data-video-pip]');
        const autoplayBtn = menu?.querySelector('[data-video-autoplay]');
        const autoplayCheck = autoplayBtn?.querySelector('.bleep-video-menu__check');

        // The speed list is a drawer that opens under its row, so the main menu
        // stays short enough for small inline players.
        const setSpeedOpen = (open) => {
            if (!speedsPanel) return;

            speedsPanel.classList.toggle('hidden', !open);
            speedToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        const setSkipOpen = (open) => {
            if (!skipsPanel) return;

            skipsPanel.classList.toggle('hidden', !open);
            skipToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
        };

        const syncSpeed = () => {
            const limit = maxRateForDuration(video.duration);
            const requested = Number(video.playbackRate) || 1;
            const rate = requested > limit + 0.001 ? limit : requested;

            if (rate !== requested) {
                video.playbackRate = rate;
            }

            speedButtons.forEach((button) => {
                const option = Number(button.dataset.videoSpeed);
                const allowed = option <= limit + 0.001;
                const active = allowed && Math.abs(option - rate) < 0.01;

                button.classList.toggle('hidden', !allowed);
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-checked', active ? 'true' : 'false');
            });

            if (speedValue) speedValue.textContent = formatSpeed(rate);
        };

        const currentSkip = () => {
            const value = Number(document.body.dataset.videoSkipSeconds) || 10;
            return Math.min(30, Math.max(5, value));
        };

        const syncSkip = () => {
            const value = currentSkip();

            skipButtons.forEach((button) => {
                const active = Number(button.dataset.videoSkip) === value;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-checked', active ? 'true' : 'false');
            });

            if (skipValue) skipValue.textContent = `${value}s`;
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
            const name = alt || decodeName(url.split('?')[0].split('/').pop() || 'video');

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
            syncSkip();
            syncLoop();
            syncAutoplay();
            syncDownload();
            syncPip();
        };

        const autoplayOn = () => document.body.dataset.autoplayVideos !== '0';

        const syncAutoplay = () => {
            if (!autoplayBtn) return;

            const on = autoplayOn();

            // Offered to everyone: signed-in users save it to their account and
            // guests keep it in localStorage.
            autoplayBtn.classList.remove('hidden');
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
                setSkipOpen(false);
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

        skipToggle?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            setSkipOpen(skipsPanel?.classList.contains('hidden'));
        });

        const saveSkip = async (value) => {
            const previous = currentSkip();

            document.body.dataset.videoSkipSeconds = String(value);
            syncSkip();
            setSkipOpen(false);

            if (document.body.dataset.authenticated !== '1') {
                try {
                    window.localStorage.setItem(GUEST_SKIP_STORAGE_KEY, String(value));
                } catch {
                    // Storage can be blocked; the choice still applies this visit.
                }

                window.dispatchEvent(new CustomEvent('preference:updated', {
                    detail: { key: 'video_skip_seconds', value },
                }));

                return;
            }

            try {
                const response = await fetch('/api/preferences/update', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ key: 'video_skip_seconds', value }),
                });

                if (!(await response.json()).success) throw new Error('rejected');

                window.dispatchEvent(new CustomEvent('preference:updated', {
                    detail: { key: 'video_skip_seconds', value },
                }));
            } catch {
                document.body.dataset.videoSkipSeconds = String(previous); // revert
                syncSkip();
            }
        };

        skipButtons.forEach((button) => {
            button.addEventListener('click', () => saveSkip(Number(button.dataset.videoSkip)));
        });

        loopBtn?.addEventListener('click', () => {
            video.loop = !video.loop;
            syncLoop();
        });

        autoplayBtn?.addEventListener('click', async () => {
            const next = !autoplayOn();

            document.body.dataset.autoplayVideos = next ? '1' : '0';
            syncAutoplay();

            if (document.body.dataset.authenticated !== '1') {
                try {
                    window.localStorage.setItem(GUEST_AUTOPLAY_STORAGE_KEY, next ? '1' : '0');
                } catch {
                    // Storage can be blocked; the choice still applies this visit.
                }

                window.dispatchEvent(new CustomEvent('preference:updated', {
                    detail: { key: 'autoplay_videos', value: next },
                }));

                return;
            }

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

        // Keep the menu row in sync while it is open.
        window.addEventListener('preference:updated', (event) => {
            if (event.detail?.key === 'media_downloads') syncDownload();
        });

        // Keep the check mark right if the setting changes elsewhere.
        window.addEventListener('preference:updated', (event) => {
            if (event.detail?.key === 'autoplay_videos') syncAutoplay();
            if (event.detail?.key === 'video_skip_seconds') syncSkip();
        });

        pipBtn?.addEventListener('click', () => {
            if (document.pictureInPictureElement === video) {
                document.exitPictureInPicture?.()?.catch?.(() => {});
                return;
            }

            video.requestPictureInPicture?.()?.catch?.(() => {});
        });

        video.addEventListener('enterpictureinpicture', syncPip);
        video.addEventListener('leavepictureinpicture', syncPip);
        video.addEventListener('ratechange', syncSpeed);
        video.addEventListener('loadedmetadata', syncSpeed);
        video.addEventListener('durationchange', syncSpeed);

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
