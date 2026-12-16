document.addEventListener('DOMContentLoaded', () => {
    const prefs = {
        showNsfw: document.body?.dataset?.showNsfw === '1',
        blurNsfw: document.body?.dataset?.blurNsfw !== '0',
    };

    /**
     * NSFW media stays deferred until it is revealed. Handing the content to
     * the lazy loader means only the images actually on screen are fetched;
     * videos go through the one-at-a-time queue in video/autoplay.js.
     */
    function loadRevealedMedia(content) {
        window.loadNewMedia?.(content);

        // The viewer just pressed View: start the first video now so the reveal
        // feels instant. The rest are left to the viewport observer/queue —
        // queuing every video here opened a stream per tile and starved the
        // upload and infinite-scroll requests on a phone.
        const first = content.querySelector('video');
        if (first) window.requestVideoLoad?.(first, { priority: true });
    }

    function clearDeferred(container) {
        // Pause all videos in the container (but keep sources cached for reuse)
        container.querySelectorAll('video').forEach(video => {
            try {
                // Hiding the cover is not the viewer pausing: keep the loaded
                // source and currentTime so View returns to the same frame and
                // the saved position is not overwritten with zero.
                if (!video.paused) {
                    video.dataset.policyPause = '1';
                    video.pause();
                }
            } catch(e) {}
        });

        // Clear image sources (images don't cache the same way as videos)
        container.querySelectorAll('img[data-media-src], img[data-src]').forEach(el => {
            el.removeAttribute('src');
            // The tile is hidden now; show its skeleton again on re-reveal.
            el.closest('[data-media-index]')?.classList.add('media-pending');
        });
    }

    function revealNsfw(bleepId, sourceElement = null, wrapperElement = null) {
        if (!bleepId) return;

        // Priority: direct wrapper > find from source element > document-wide search
        let wrapper = wrapperElement;

        if (!wrapper && sourceElement) {
            wrapper = sourceElement.closest('.nsfw-wrapper, .bleep-nsfw-wrapper');
        }

        // Fallback to document-wide search if wrapper not found
        if (!wrapper) {
            wrapper = document.querySelector(`.nsfw-wrapper[data-bleep-id="${bleepId}"], .bleep-nsfw-wrapper[data-bleep-id="${bleepId}"]`);
        }

        if (!wrapper) {
            console.error('NSFW wrapper not found for bleepId:', bleepId);
            return;
        }

        // console.log('Revealing NSFW content for bleep:', bleepId);

        try { sessionStorage.setItem(`nsfw_viewed_${bleepId}`, '1'); } catch (e) {}

        // Find elements within the wrapper (not by data-bleep-id)
        const content = wrapper.querySelector('.nsfw-content');
        const placeholder = wrapper.querySelector('.nsfw-placeholder');
        const normalContent = wrapper.querySelector('.normal-bleep-content');

        if (content) {
            const txt = content.getAttribute('data-bleep-message') || '';
            const msg = content.querySelector('.nsfw-message');
            if (msg) msg.textContent = txt;

            // Mark the wrapper revealed before asking for media, otherwise the
            // lazy loader still treats the tiles as covered and skips them.
            wrapper.dataset.revealed = '1';
            content.classList.remove('hidden');

            if (window.initVideoPlayers) {
                window.initVideoPlayers(content);
            }

            loadRevealedMedia(content);

            // Add red border to indicate NSFW content
            content.classList.add('border-2', 'border-red-500/20', 'rounded-lg', 'p-1');
        } else {
            console.error('NSFW content container not found');
        }

        // Hide normal content and placeholder when revealing NSFW
        if (normalContent) normalContent.classList.add('hidden');
        if (placeholder) placeholder.classList.add('hidden');

        // Re-render Lucide icons if they exist in the revealed content
        if (window.createLucideIcons) window.createLucideIcons(content);
    }

    function hideNsfw(bleepId, sourceElement = null, wrapperElement = null) {
        if (!bleepId) return;

        // Priority: direct wrapper > find from source element > document-wide search
        let wrapper = wrapperElement;

        if (!wrapper && sourceElement) {
            wrapper = sourceElement.closest('.nsfw-wrapper, .bleep-nsfw-wrapper');
        }

        // Fallback to document-wide search if wrapper not found
        if (!wrapper) {
            wrapper = document.querySelector(`.nsfw-wrapper[data-bleep-id="${bleepId}"], .bleep-nsfw-wrapper[data-bleep-id="${bleepId}"]`);
        }

        if (!wrapper) return;

        try { sessionStorage.removeItem(`nsfw_viewed_${bleepId}`); } catch (e) {}

        // Find elements within the wrapper
        const content = wrapper.querySelector('.nsfw-content');
        const placeholder = wrapper.querySelector('.nsfw-placeholder');
        const normalContent = wrapper.querySelector('.normal-bleep-content');

        if (content) {
            const msg = content.querySelector('.nsfw-message');
            if (msg) msg.textContent = '';
            content.classList.add('hidden');

            // Remove red border
            content.classList.remove('border-2', 'border-red-500/20', 'rounded-lg', 'p-1');

            clearDeferred(content);
        }

        // Don't show normal content when hiding NSFW - only show placeholder
        if (normalContent) normalContent.classList.add('hidden');
        if (placeholder) placeholder.classList.remove('hidden');

        delete wrapper.dataset.revealed;
    }

    // expose helper so edit.js can call it to apply live update changes without duplicating logic
    window.applyLiveBleepUpdate = function (b) {
        const wrapper = document.querySelector(`.nsfw-wrapper[data-bleep-id="${b.id}"], .bleep-nsfw-wrapper[data-bleep-id="${b.id}"]`);
        if (!wrapper) return;

        const isNsfw = !!b.is_nsfw;
        wrapper.setAttribute('data-is-nsfw', isNsfw ? '1' : '0');

        const placeholder = wrapper.querySelector('.nsfw-placeholder');
        const content = wrapper.querySelector('.nsfw-content');
        const normalContent = wrapper.querySelector('.normal-bleep-content');
        const plainMsg = normalContent?.querySelector('.bleep-message');
        const gallery = normalContent?.querySelector('.bleep-media-gallery, [data-bleep-media]');

        if (isNsfw) {
            if (placeholder) placeholder.classList.remove('hidden');
            if (content) content.classList.add('hidden');
            if (normalContent) normalContent.classList.add('hidden');
            if (content) clearDeferred(content);
        } else {
            if (placeholder) placeholder.classList.add('hidden');
            if (content) {
                const msgN = content.querySelector('.nsfw-message');
                if (msgN) msgN.textContent = '';
                content.classList.add('hidden');
                clearDeferred(content);
            }
            if (normalContent) normalContent.classList.remove('hidden');
            if (plainMsg) plainMsg.textContent = b.message;
            if (gallery) {
                // The edit just turned an NSFW bleep back into a normal one;
                // hand the tiles to the lazy loader so only visible media loads.
                window.loadNewMedia?.(gallery);
            }
        }
    };

    // click handlers
    document.addEventListener('click', (e) => {
        const ageAccept = e.target.closest('[data-nsfw-age-accept]');
        if (ageAccept) {
            const gate = ageAccept.closest('[data-nsfw-age-gate]');
            const content = document.querySelector('[data-nsfw-age-content]');

            gate?.remove();
            content?.classList.remove('hidden');

            content?.querySelectorAll('.bleep-nsfw-wrapper[data-bleep-id]').forEach((wrapper) => {
                wrapper.dataset.ageAccepted = '1';
                revealNsfw(wrapper.getAttribute('data-bleep-id'), null, wrapper);
            });

            if (window.lucide) window.lucide.createIcons();

            return;
        }

        const reveal = e.target.closest('.nsfw-reveal-btn');
        if (reveal) {
            // Viewing is always an explicit choice. The account preference
            // only decides whether content starts revealed or covered.
            revealNsfw(reveal.getAttribute('data-bleep-id'), reveal);
            return;
        }
        const hideBtn = e.target.closest('.hide-nsfw-btn');
        if (hideBtn) { hideNsfw(hideBtn.getAttribute('data-bleep-id'), hideBtn); return; }
    });

    // Expose helper to initialize NSFW state for dynamically loaded content
    window.initializeNsfwWrappers = function(container) {
        const target = container || document;
        target.querySelectorAll('.nsfw-wrapper[data-bleep-id], .bleep-nsfw-wrapper[data-bleep-id]').forEach(w => {
            const id = w.getAttribute('data-bleep-id');
            const isNsfw = w.getAttribute('data-is-nsfw') === '1';
            if (!isNsfw) return;

            if (!prefs.showNsfw) {
                // Keep the cover, but leave the View button fully usable: the
                // preference controls auto-reveal, not permission to open.
                hideNsfw(id, null, w);
                return;
            }

            if (!prefs.blurNsfw) {
                revealNsfw(id, null, w);
                return;
            }

            // When blur is enabled, hide by default unless revealed in this session
            try {
                if (id && sessionStorage.getItem(`nsfw_viewed_${id}`) === '1') {
                    revealNsfw(id, null, w);
                } else {
                    hideNsfw(id, null, w);
                }
            } catch (e) {
                hideNsfw(id, null, w);
            }
        });
    };

    // apply initial preference state
    window.initializeNsfwWrappers();
});
