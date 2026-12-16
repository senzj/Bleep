// Builds the custom control bar by composing independent control modules.
//
// Each control exports { name, html(ctx), mount(ctx) }. To add, remove or
// reorder a control, edit CONTROLS below. A control that throws is logged and
// skipped, so one broken control can't take the rest of the bar down.
//
// Replaces the browser's native controls with a compact bar that follows the
// app's Tailwind/DaisyUI theme. Comment videos keep native controls because
// they are mounted by Vue and manage their own lifecycle.
//
// `viewer` is used by the expanded media viewer: it may use the custom chrome
// even though it opts out of autoplay, and its fullscreen action is the viewer
// itself, so no native fullscreen button is offered.
import { renderIcons } from '../utils.js';
import { playback } from './playback.js';
import { timeline } from './timeline.js';
import { volume } from './volume.js';
import { download } from './download.js';
import { settings } from './settings.js';
import { fullscreen } from './fullscreen.js';
import { buffering } from './buffering.js';
import { resume } from './resume.js';
import { gestures } from './gestures.js';

// Visual order, left to right. (The settings menu is absolutely positioned.)
// `gestures` and `resume` render no bar HTML; they only bind surface input and
// overlays.
const CONTROLS = [playback, timeline, volume, download, settings, fullscreen, buffering, resume, gestures];

export function attachCustomVideoControls(video, { viewer = false } = {}) {
    if (video.dataset.customControls === '1') return;
    if (video.hasAttribute('data-no-autoplay') && !viewer) return;
    if (video.hasAttribute('data-native-controls')) return;

    const host = video.parentElement;
    if (!host) return;

    video.dataset.customControls = '1';
    video.tabIndex = 0;
    video.removeAttribute('controls');

    if (getComputedStyle(host).position === 'static') {
        host.classList.add('relative');
    }
    host.classList.add('group');
    host.classList.add('bleep-video-shell');

    const bar = document.createElement('div');
    bar.className = `bleep-video-controls${viewer ? ' bleep-video-controls--viewer' : ''}`;
    bar.dataset.videoControls = '1';

    // Shared context handed to every control. `actions` lets controls expose
    // behaviour to each other (e.g. fullscreen -> settings menu) without
    // importing one another.
    const ctx = { video, host, bar, viewer, actions: {} };

    bar.innerHTML = CONTROLS.map((control) => control.html(ctx)).join('');

    // Keep control interaction from bubbling into the gallery click handler.
    ['click', 'pointerdown', 'dblclick'].forEach((type) => {
        bar.addEventListener(type, (event) => event.stopPropagation());
    });

    host.appendChild(bar);

    CONTROLS.forEach((control) => {
        try {
            control.mount(ctx);
        } catch (error) {
            console.error(`[video-controls] "${control.name}" failed to mount`, error);
        }
    });

    renderIcons(bar);
}
