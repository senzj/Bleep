// One video source is fetched at a time.
//
// Every open media connection competes for the same PHP worker, so asking a
// feed to start a dozen videos at once starves uploads and the infinite-scroll
// request (that is the "failed to load more bleeps" a phone sees on a LAN).
// This queue only starts the next automatic load after the current video has
// metadata, was stopped, or gave up, and only for videos that are actually on
// screen. A deliberate tap still loads synchronously in playback.js so the
// mobile user activation is never lost.
import { isVideoSourceLoaded, loadVideoSource } from './source.js';

const pending = [];
const timers = new WeakMap();
const states = new WeakMap();

let active = null;

// A LAN stream of a large file can be slow to produce metadata. Waiting any
// longer than this would block the rest of the feed behind one stuck video.
const METADATA_TIMEOUT = 12000;

// Videos just below the fold are worth warming, the rest of the feed is not.
const PREFETCH_MARGIN = 400;

const READY_EVENTS = ['loadedmetadata', 'loadeddata', 'canplay'];

const isHiddenOrCovered = (video) => {
    const content = video.closest('.nsfw-content');

    if (content) {
        const wrapper = content.closest('.bleep-nsfw-wrapper, .nsfw-wrapper');
        if (wrapper?.dataset.revealed !== '1') return true;
    }

    // display:none ancestors (hidden duplicate copy, closed modal)
    return video.getClientRects().length === 0;
};

const isNearViewport = (video, margin = PREFETCH_MARGIN) => {
    const rect = video.getBoundingClientRect();

    return rect.bottom > -margin && rect.top < window.innerHeight + margin;
};

/** Comments opt out of feed loading, so the queue leaves them alone. */
const isEligible = (video, { ignoreViewport = false } = {}) => {
    if (!video || !video.isConnected) return false;

    const state = states.get(video);
    if (state === 'loaded' || state === 'loading') return false;

    return !video.hasAttribute('data-no-autoplay')
        && !isHiddenOrCovered(video)
        && (ignoreViewport || isNearViewport(video))
        && !isVideoSourceLoaded(video);
};

function clearTimer(video) {
    const timer = timers.get(video);

    if (timer) {
        window.clearTimeout(timer);
    }

    timers.delete(video);
}

function settle(video, state) {
    clearTimer(video);
    states.set(video, state);

    if (active === video) {
        active = null;
    }

    pump();
}

function pump() {
    while (!active && pending.length > 0) {
        const video = pending.shift();

        if (isEligible(video)) {
            start(video);
        } else {
            states.delete(video);
        }
    }
}

function start(video) {
    active = video;
    states.set(video, 'loading');

    let settled = false;

    const done = (state = 'loaded') => {
        if (settled) return;

        settled = true;

        READY_EVENTS.forEach((name) => video.removeEventListener(name, done));
        video.removeEventListener('error', onError);

        settle(video, state);
    };

    const onError = () => done('error');

    READY_EVENTS.forEach((name) => video.addEventListener(name, done, { once: true }));
    video.addEventListener('error', onError, { once: true });
    timers.set(video, window.setTimeout(() => done('loaded'), METADATA_TIMEOUT));

    const started = loadVideoSource(video);

    if (video.readyState >= 1) {
        done('loaded');

        return;
    }

    // A source that is already set (retry or re-reveal) is still fetching; only
    // give up when there is nothing at all to load.
    if (!started && !isVideoSourceLoaded(video)) {
        done('loaded');
    }
}

/**
 * Ask for a video to load its source. Safe to call repeatedly: a video that is
 * already queued, loading, or loaded is ignored.
 *
 * @returns {boolean} true when the video was added to the queue.
 */
export function requestVideoLoad(video, { priority = false, ignoreViewport = false } = {}) {
    if (!video) return false;

    const state = states.get(video);

    if (state === 'loaded' || state === 'loading' || active === video) {
        return false;
    }

    if (state !== 'queued' && !isEligible(video, { ignoreViewport })) {
        return false;
    }

    const queuedAt = pending.indexOf(video);

    if (queuedAt !== -1) {
        if (priority && queuedAt > 0) {
            pending.unshift(pending.splice(queuedAt, 1)[0]);
        }

        return false;
    }

    states.set(video, 'queued');

    if (priority) {
        pending.unshift(video);
    } else {
        pending.push(video);
    }

    pump();

    return true;
}

/**
 * Load a video again after a failure. The source is re-applied and the request
 * goes to the front of the queue so a tap on Retry feels immediate.
 */
export function reloadVideo(video) {
    if (!video) return false;

    clearTimer(video);

    if (active === video) {
        active = null;
    }

    states.delete(video);

    const source = video.querySelector('source');
    const src = source
        ? (source.dataset.src || source.dataset.mediaSrc || source.getAttribute('src'))
        : video.getAttribute('src');

    if (source && src) {
        source.setAttribute('src', src);
        source.removeAttribute('data-src');
        source.removeAttribute('data-media-src');
    }

    try {
        video.load();
    } catch {
        // Element may already be torn down.
    }

    return requestVideoLoad(video, { priority: true, ignoreViewport: true });
}

/**
 * Warm the next video in reading order once one finishes playing, so the next
 * tile is ready without loading the whole feed up front.
 */
export function prefetchNextVideo(video) {
    if (!video?.isConnected) {
        return false;
    }

    const videos = [...document.querySelectorAll('video')];
    const after = videos.indexOf(video) + 1;

    for (let index = after; index < videos.length; index++) {
        if (isEligible(videos[index])) {
            return requestVideoLoad(videos[index]);
        }
    }

    return false;
}

/** Test hook: how many videos are waiting for their turn. */
export function pendingVideoLoads() {
    return pending.length;
}
