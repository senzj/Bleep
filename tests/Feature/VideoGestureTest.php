<?php

it('caps skip bursts at thirty seconds and reads the preferences', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));

    expect($source)
        ->toContain('MAX_BURST_SECONDS = 30')
        ->toContain('BURST_WINDOW_MS = 900')
        ->toContain('dataset.videoSkipSeconds')
        ->toContain('dataset.videoHoldSpeed')
        ->toContain('burstTotal');
});

it('handles keyboard skips, holds and the vertical ramp', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));

    expect($source)
        ->toContain("event.key === 'ArrowLeft'")
        ->toContain("event.key === 'ArrowRight'")
        ->toContain('RAMP_STEP = 0.5')
        ->toContain('RAMP_PX = 40')
        ->toContain('HOLD_BASE_RATE = 1.5')
        ->toContain('holdCeiling')
        ->toContain('maxRateForDuration')
        ->toContain('touchAction');
});

it('renders a compact text-only gesture chip', function () {
    $js = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    // Text only: the old icon inside the chip made the pill too tall and wide.
    expect($js)
        ->toContain('bleep-video-gesture-indicator')
        ->toContain('showSkip')
        ->toContain('showHold')
        ->toMatch('/feedback\.innerHTML = `<span class="bleep-video-gesture-indicator">\$\{label\}<\/span>`/');
    expect($css)
        ->toContain('.bleep-video-gesture-indicator')
        ->toMatch('/\.bleep-video-gesture-indicator \{[^}]*min-width: 2\.5rem;[^}]*height: 2rem;[^}]*font-size: 0\.8rem;/s')
        ->not->toContain('.bleep-video-gesture-indicator i');
});

it('makes the video focusable for keyboard gestures', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/index.js'));

    expect($source)->toContain('video.tabIndex = 0');
});

it('reads the saved hold preference but never exceeds the duration ceiling', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));

    expect($source)
        ->toContain("from '../rates.js'")
        ->toContain('const durationCeiling = () => maxRateForDuration(video.duration)')
        ->toContain('Math.min(saved, ceiling)')
        ->toContain('video.playbackRate = rampedRate');
});

it('restores the custom bar on feed videos while the picture opens the viewer', function () {
    $controls = file_get_contents(resource_path('js/bleep/posts/media/video/controls/index.js'));
    $tile = file_get_contents(resource_path('views/components/media/tile.blade.php'));

    // Feed cards show the same chrome as every other player. The old skip
    // left bleep videos with no visible playback controls at all.
    expect($controls)->not->toContain("video.closest('[data-media-index]')");

    // The video surface stays click-through so a tap on the picture reaches
    // the tile and opens the media viewer; the bar above it remains clickable.
    expect($tile)
        ->toContain('pointer-events-none')
        ->not->toContain('controls');
});

it('does not treat a released hold as a tap', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));

    expect($source)
        ->toContain('pressHadHold')
        ->toMatch('/pressHadHold\s*=\s*true/')
        ->toMatch('/const wasHolding = pressHadHold;/')
        ->toMatch('/if \(wasHolding\) \{[\s\S]*?lastTap = 0;[\s\S]*?return;/');
});

it('caps playback speed by video duration', function () {
    $source = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $rates = file_get_contents(resource_path('js/bleep/posts/media/video/rates.js'));

    expect($source)
        ->toContain('maxRateForDuration(video.duration)')
        ->toContain('durationCeiling')
        ->toContain('RAMP_STEP = 0.5');

    expect($rates)
        ->toContain('maxRateForDuration')
        ->toContain('600')
        ->toContain('1800')
        ->toContain('3600')
        ->toContain('3.5')
        ->toContain('4');
});

it('shows a top-centre drag-down hint while holding', function () {
    $js = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($js)
        ->toContain('bleep-video-hold-hint')
        ->toContain('Drag down for faster speed')
        ->toContain('chevron-down');

    expect($css)
        ->toContain('.bleep-video-hold-hint')
        ->toMatch('/\.bleep-video-hold-hint \{[^}]*top:\s*[^;]+;[^}]*left:\s*50%;/s');
});

it('lets fullscreen video receive the gestures that gallery tiles skip', function () {
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    // Feed tiles keep the picture click-through so a tap opens the viewer.
    // Fullscreen has no viewer to open, and the gesture handlers live on the
    // <video>, so the fullscreen rules must hand pointer events back.
    expect($css)->toMatch(
        '/\.bleep-video-shell:fullscreen video[\s\S]*?pointer-events:\s*auto;/',
    );
});

it('keeps keyboard shortcuts alive and hides focus rings on the playing surface', function () {
    $gestures = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $fullscreen = file_get_contents(resource_path('js/bleep/posts/media/video/controls/fullscreen.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    // A focused control button used to swallow arrow keys in fullscreen; the
    // document-level handler scopes shortcuts to the active fullscreen shell.
    expect($gestures)
        ->toContain("document.addEventListener('keydown', onKeyDown)")
        ->toContain("document.addEventListener('keyup', onKeyUp)")
        ->toContain('isKeyboardShortcutContext')
        ->toContain('document.fullscreenElement === currentShell')
        ->toContain('currentShell?.contains(target)');

    // Entering fullscreen focuses the video so gestures work immediately.
    expect($fullscreen)
        ->toContain('video.focus?.({ preventScroll: true })')
        ->toContain("!video.classList.contains('hidden')");

    // Focusing the video must never paint a focus outline or tap highlight
    // border around the picture in normal or fullscreen playback.
    expect($css)
        ->toMatch('/\.bleep-video-shell video \{[^}]*outline:\s*none;/s')
        ->toMatch('/\.bleep-video-shell video \{[^}]*-webkit-tap-highlight-color:\s*transparent;/s')
        ->toMatch('/\.bleep-video-shell:fullscreen video[\s\S]*?outline:\s*none\s*!important;/s')
        ->toContain('-webkit-touch-callout: none');
});

it('hides the chat play overlay once the custom bar owns gestures', function () {
    $video = file_get_contents(resource_path('js/vue/Chat/components/media/Video.vue'));

    // A full-surface play button over a custom-controlled video swallows the
    // single/double taps that the gesture layer needs.
    expect($video)
        ->toContain('customControlsReady')
        ->toContain('v-if="!isPlaying && !customControlsReady"');
});

it('fullscreens the player shell and hides gallery overlays', function () {
    $controls = file_get_contents(resource_path('js/bleep/posts/media/video/controls/index.js'));
    $fullscreen = file_get_contents(resource_path('js/bleep/posts/media/video/controls/fullscreen.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));
    $grid = file_get_contents(resource_path('views/components/media/grid.blade.php'));

    expect($controls)->toContain("host.classList.add('bleep-video-shell')");
    expect($fullscreen)
        ->toContain('const fullscreenTarget = () => video.parentElement || host;')
        ->not->toContain("host.closest('[data-media-index]')");
    expect($css)
        ->toContain('.bleep-video-shell:fullscreen')
        ->toContain('object-fit: contain')
        ->toContain('env(safe-area-inset-bottom)')
        ->toMatch('/\.bleep-video-shell:fullscreen[^{]*\.media-skeleton/s')
        ->toMatch('/\.bleep-video-shell:fullscreen[^{]*\[data-media-overflow\]/s');
    expect($grid)->toContain('data-media-overflow');
});
