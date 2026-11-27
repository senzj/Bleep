// Autoplay-on-view, "only one thing plays at a time", and remembering whether a
// pause was the viewer's choice or the page's. No UI lives here.
import { isVideoSourceLoaded, loadVideoSource } from './source.js';

let videoObserver = null;
const AUTOPLAY_ENABLED = document.body?.dataset?.autoplayVideos !== '0';
const RESUME_MEDIA_ON_VIEW = document.body?.dataset?.resumeMediaOnView === '1';

/** Pausing for layout/autoplay reasons is not the viewer choosing to pause. */
export function pauseProgrammatically(media) {
    if (!media || media.paused) return;

    media.dataset.policyPause = '1';
    media.pause();
}

/** Muted autoplay (browser policy), unless the viewer deliberately paused. */
function tryAutoplay(video) {
    if (!AUTOPLAY_ENABLED) return;

    // Double safety
    if (video.hasAttribute('data-no-autoplay')) return;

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

export function createVideoObserver() {
    if (!AUTOPLAY_ENABLED) return null;
    if (videoObserver) return videoObserver;

    videoObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const video = entry.target;

            // Skip comment videos entirely
            if (video.hasAttribute('data-no-autoplay')) {
                return;
            }

            // A promoted mini player is fixed on screen; its visibility is no
            // longer a signal for the feed's autoplay behaviour.
            if (video.closest('[data-mini-promoted]')) {
                return;
            }

            if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                if (!isVideoSourceLoaded(video)) {
                    loadVideoSource(video);
                }

                if (video.readyState >= 1) {
                    tryAutoplay(video);
                } else {
                    video.addEventListener(
                        'loadedmetadata',
                        () => tryAutoplay(video),
                        { once: true }
                    );
                }
            } else if (!entry.isIntersecting) {
                if (window.bleepMediaPolicy) {
                    window.bleepMediaPolicy.handleElementLeftView(video);
                } else if (!video.paused) {
                    video.pause();
                }
            }
        });
    }, {
        threshold: [0, 0.5, 1.0],
        rootMargin: '0px',
    });

    return videoObserver;
}

function syncObservation(video) {
    if (!video.hasAttribute('data-no-autoplay')) {
        // Observe non-comment videos for autoplay
        videoObserver?.observe(video);
    } else {
        // Unobserve comment videos to prevent autoplay logic from affecting them
        videoObserver?.unobserve(video);
    }
}

export function pauseAllVideosExcept(currentVideo) {
    document.querySelectorAll('video').forEach((video) => {
        if (video !== currentVideo && !video.paused) {
            pauseProgrammatically(video);
        } else {
            syncObservation(video);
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
        } else {
            syncObservation(video);
        }
    });
}

/** play/pause listeners that implement the single-player + user-pause rules. */
export function bindPlaybackPolicy(video) {
    video.addEventListener('play', () => {
        delete video.dataset.policyPause;
        delete video.dataset.userPaused;

        // Programmatic plays (autoplay, viewer handoff) may arrive before the
        // deferred source exists. Load it and re-ask for playback without
        // pausing first, so the request is not lost on touch devices that
        // reject delayed play calls.
        if (!isVideoSourceLoaded(video)) {
            loadVideoSource(video);
            video.play().catch(() => {});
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
            delete video.dataset.policyPause;

            return;
        }

        if (!video.ended) {
            video.dataset.userPaused = '1';
        }
    });
}
