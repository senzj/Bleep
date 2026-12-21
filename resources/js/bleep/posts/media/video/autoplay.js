// Autoplay-on-view, "only one thing plays at a time", and remembering whether a
// pause was the viewer's choice or the page's. No UI lives here.
import { prefetchNextVideo, requestVideoLoad } from './queue.js';
import { isVideoSourceLoaded } from './source.js';

let videoObserver = null;
const RESUME_MEDIA_ON_VIEW = document.body?.dataset?.resumeMediaOnView === '1';

const autoplayEnabled = () => document.body?.dataset?.autoplayVideos !== '0';

const mostlyInViewport = (el) => {
    const rect = el.getBoundingClientRect();
    const visible = Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, 0);

    return rect.height > 0 && visible / rect.height >= 0.5;
};

window.addEventListener('preference:updated', (event) => {
    if (event.detail?.key !== 'autoplay_videos') return;

    const enabled = Boolean(event.detail.value);
    document.body.dataset.autoplayVideos = enabled ? '1' : '0';

    // The toggle is meant to take effect immediately, not on the next visit.
    if (!enabled) {
        pauseAllVideos();

        return;
    }

    const candidate = [...document.querySelectorAll('video:not([data-no-autoplay])')]
        .find((video) => mostlyInViewport(video) && video.getClientRects().length > 0);

    if (candidate) {
        requestVideoLoad(candidate, { priority: true });
        autoplayWhenReady(candidate);
    }
});

/** Muted autoplay (browser policy), unless the viewer deliberately paused. */
function tryAutoplay(video) {
    if (!autoplayEnabled()) return;

    // Double safety
    if (video.hasAttribute('data-no-autoplay')) return;

    // A restored position waits behind the continue/start prompt until the
    // viewer picks one.
    if (video.dataset.resumeChoice === '1') return;

    // A deliberate pause survives scrolling away and back unless the viewer
    // opted into resuming videos automatically.
    if (video.dataset.userPaused === '1' && !RESUME_MEDIA_ON_VIEW) return;

    if (video.paused) {
        video.muted = true;
        pauseAllVideosExcept(video);
        if (window.pauseAllAudio) {
            window.pauseAllAudio();
        }

        video.play().catch(() => {
            // Autoplay blocked — expected
        });
    }
}

/**
 * The queued source arrives later, so playback is armed for the moment the
 * video has metadata instead of trying to play an element with no source.
 */
function autoplayWhenReady(video) {
    if (video.dataset.autoplayArmed === '1') return;

    video.dataset.autoplayArmed = '1';

    const play = () => {
        delete video.dataset.autoplayArmed;

        if (mostlyInViewport(video)) {
            tryAutoplay(video);
        }
    };

    if (video.readyState >= 1) {
        play();

        return;
    }

    video.addEventListener('loadedmetadata', play, { once: true });

    // A video that never produces metadata must not stay "armed" forever, or
    // scrolling back to it would skip autoplay.
    window.setTimeout(() => {
        if (video.dataset.autoplayArmed === '1') {
            delete video.dataset.autoplayArmed;
        }
    }, 20000);
}

export function createVideoObserver() {
    if (videoObserver) return videoObserver;

    const skip = (video) =>
        video.hasAttribute('data-no-autoplay') || video.closest('[data-mini-promoted]');

    // Starts the source only once the tile is actually on screen. Preloading
    // 200px ahead used to open a stream for every nearby video, which is what
    // saturated a LAN connection and made uploads fail.
    const loader = new IntersectionObserver((entries) => {
        entries.forEach(({ target: video, isIntersecting, intersectionRatio }) => {
            if (skip(video) || !isIntersecting || intersectionRatio <= 0) return;

            requestVideoLoad(video);
        });
    }, { rootMargin: '0px 0px', threshold: [0, 0.15] });

    // Autoplay and pause decisions use the real viewport.
    const player = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const video = entry.target;

            if (skip(video)) return;

            if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                if (!autoplayEnabled()) return;

                requestVideoLoad(video);
                autoplayWhenReady(video);
            } else if (!entry.isIntersecting) {
                if (window.bleepMediaPolicy) {
                    window.bleepMediaPolicy.handleElementLeftView(video);
                } else if (!video.paused) {
                    video.pause();
                }
            }
        });
    }, { threshold: [0, 0.5, 1.0] });

    // Same observe/unobserve API as before, so the other files don't change.
    videoObserver = {
        observe(video) {
            loader.observe(video);
            player.observe(video);
        },
        unobserve(video) {
            loader.unobserve(video);
            player.unobserve(video);
        },
    };

    return videoObserver;
}

export function pauseAllVideosExcept(currentVideo) {
    // Re-observing every video on each play caused an observation storm (and a
    // fresh source request per tile on mobile). Pausing is all that is needed;
    // the existing observers keep working.
    document.querySelectorAll('video').forEach((video) => {
        if (video !== currentVideo && !video.paused) {
            pauseProgrammatically(video);
        }
    });
}

export function pauseAllVideos(container = document) {
    if (container instanceof Event) {
        container = document;
    }

    if (!container || typeof container.querySelectorAll !== 'function') {
        container = document;
    }

    container.querySelectorAll('video').forEach((video) => {
        if (!video.paused) {
            pauseProgrammatically(video);
        }
    });
}

/** Pausing for layout/autoplay reasons is not the viewer choosing to pause. */
export function pauseProgrammatically(media) {
    if (!media || media.paused) return;

    media.dataset.policyPause = '1';
    media.pause();
}

/** play/pause listeners that implement the single-player + user-pause rules. */
export function bindPlaybackPolicy(video) {
    // iOS pauses some clips while the native fullscreen player seeks or skips.
    // Remember whether playback was actually running so the seek can resume it
    // without reloading the source (and therefore without rebuilding the
    // viewer). A normal pause clears the intent; a pause caused by seeking
    // does not.
    let playbackIntent = !video.paused;
    let resumeAfterSeek = false;

    video.addEventListener('play', () => {
        playbackIntent = true;
        resumeAfterSeek = false;
        delete video.dataset.policyPause;
        delete video.dataset.userPaused;

        // Programmatic plays (autoplay, viewer handoff) may arrive before the
        // deferred source exists. Ask the queue for it instead of calling
        // play() again here, which recursed into this listener.
        if (!isVideoSourceLoaded(video)) {
            requestVideoLoad(video, { priority: true });

            return;
        }

        pauseAllVideosExcept(video);
        // Pause all audio players
        if (window.pauseAllAudio) {
            window.pauseAllAudio();
        }
    });

    // Remember an explicit viewer pause. Policy/autoplay pauses carry the
    // policyPause marker and are not treated as user intent.
    video.addEventListener('pause', () => {
        if (video.dataset.policyPause === '1') {
            playbackIntent = false;
            delete video.dataset.policyPause;

            return;
        }

        // The browser briefly pauses while scrubbing in the iOS fullscreen
        // player; that is not the viewer choosing to stop.
        if (video.seeking || resumeAfterSeek) {
            return;
        }

        playbackIntent = false;

        if (!video.ended) {
            video.dataset.userPaused = '1';
        }
    });

    video.addEventListener('seeking', () => {
        if (playbackIntent && !video.ended) {
            resumeAfterSeek = true;
        }
    });

    video.addEventListener('seeked', () => {
        if (!resumeAfterSeek) return;

        resumeAfterSeek = false;

        if (video.paused && !video.ended) {
            video.play().catch(() => {});
        }
    });

    // The next video is warmed only after the current one is done, so a feed
    // never opens a stream for tiles the viewer has not reached yet.
    video.addEventListener('ended', () => {
        playbackIntent = false;
        resumeAfterSeek = false;
        prefetchNextVideo(video);
    });
}
