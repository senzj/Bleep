<?php

it('removes fullscreen from the video menu but keeps the skip submenu', function () {
    $settings = file_get_contents(resource_path('js/bleep/posts/media/video/controls/settings.js'));

    expect($settings)
        ->not->toContain('data-video-fullscreen-menu')
        ->not->toContain('Fullscreen</span>')
        ->toContain('data-video-skip-toggle')
        ->toContain('data-video-skip')
        ->toContain('video_skip_seconds');
});

it('opens the volume popover with a tap and shows a grabbable thumb', function () {
    $volume = file_get_contents(resource_path('js/bleep/posts/media/video/controls/volume.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($volume)
        ->not->toContain('LONG_PRESS_MS')
        ->not->toContain('longPressed')
        ->toContain("toggleBtn?.addEventListener('click'")
        ->toContain('bleep-video-volume-slider')
        ->toContain("setProperty('--volume'");
    expect($css)
        ->toContain('.bleep-video-volume-slider')
        ->toContain('.bleep-video-controls input[type="range"].bleep-video-volume-slider')
        ->toContain('height: 4px')
        ->toContain('::-webkit-slider-thumb')
        ->toContain('width: 14px');
});

it('restores playback speed after a hold and anchors feedback to the seek bar', function () {
    $gestures = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($gestures)
        ->toContain("window.addEventListener('pointerup', endHold, true)")
        ->toContain('video.playbackRate = Number.isFinite(previousRate)')
        ->toContain("querySelector('[data-video-seek]')")
        ->toContain('positionFeedback')
        ->toContain('is-gesture');
    expect($css)
        ->toContain('.bleep-video-seek.is-gesture')
        ->toContain('transform: translateX(-50%)');
});

it('rebinds the seek preview when the player source changes', function () {
    $timeline = file_get_contents(resource_path('js/bleep/posts/media/video/controls/timeline.js'));

    expect($timeline)
        ->toContain('syncPreviewSource')
        ->toContain('previewVideo.dataset.previewSrc')
        ->toContain("video.addEventListener('loadstart'")
        ->toContain("video.addEventListener('emptied'")
        ->toContain("preview.classList.remove('has-frame'")
        ->toContain('frameCache.clear();')
        ->toContain('lastFrameTime = null');
});

it('releases a stuck seek preview and runs the newest target', function () {
    $timeline = file_get_contents(resource_path('js/bleep/posts/media/video/controls/timeline.js'));

    expect($timeline)
        // A guard must clear the spinner even when the browser never fires
        // `seeked` (coalesced/aborted seeks).
        ->toContain('seekToken')
        ->toContain('if (token !== seekToken) return;')
        ->toContain("preview.classList.remove('is-loading')")
        // The newest queued (or still visible) target wins after the guard fires.
        ->toContain('const next = pendingTime ?? (preview?.classList.contains(\'is-visible\') ? latestTarget : null);')
        ->toContain('pendingTime = null;')
        ->toContain('if (next !== null) {')
        ->toContain('requestFrame(next);')
        // Late `seeked` events must not clear the in-flight seek or capture
        // the wrong frame after a retry.
        ->toContain('if (!seeking) return;')
        ->toContain('Math.abs(actual - target) > 0.05')
        // With preload="metadata" the start position may not have a frame
        // loaded; nudge the same-time seek so data is actually fetched.
        ->toContain('previewVideo.readyState < 2')
        ->toContain('previewVideo.currentTime = Math.min(target + 0.01, Math.max(0, span - 0.001));');
});
