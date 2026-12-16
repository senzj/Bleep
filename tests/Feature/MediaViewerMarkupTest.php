<?php

it('renders the media viewer with an instant-open loader', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('id="media-modal-loader"', false)
        ->assertSee('id="media-modal-image"', false)
        ->assertSee('id="media-modal-video"', false)
        ->assertDontSee('id="media-modal-video-source"', false);
});

it('renders the image viewer without an empty source attribute', function () {
    $response = $this->get('/')->assertOk();

    expect($response->getContent())
        ->toContain('id="media-modal-image"')
        ->not->toMatch('/id="media-modal-image"[\s\S]{0,120}?src=""/');
});

it('declares the navigation token that cancels stale media loads', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)->toMatch('/let navigationToken = 0;/');
});

it('moves the live feed video into the viewer instead of reloading it', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));
    $css = file_get_contents(resource_path('css/bleep/media/viewer.css'));

    expect($source)
        ->toContain('adoptInlineVideo')
        ->toContain('releaseAdoptedVideo')
        ->toContain('activeAdoption')
        ->toContain('bleep-video-adopted')
        ->toContain('window.bleepOpenMediaViewer')
        ->not->toContain('captureInlineVideo')
        ->not->toContain('syncViewerVideoToInline');

    expect($css)
        ->toContain('#media-modal-video-stage.is-adopting')
        ->toContain('.bleep-video-adopted');
});

it('lets the viewer video stage and its inline video expand past their preview size', function () {
    $blade = file_get_contents(resource_path('views/components/subcomponents/bleeps/mediamodal.blade.php'));
    $viewerCss = file_get_contents(resource_path('css/bleep/media/viewer.css'));
    $videoCss = file_get_contents(resource_path('css/bleep/media/video.css'));

    // Inline !important sizes beat fullscreen rules; the preview size lives in
    // normal styles so the fullscreen selectors can take over. The image
    // preview keeps its own inline sizing.
    expect($blade)
        ->toContain('style="width: auto; height: auto; max-width: 95vw; max-height: 85vh; object-fit: contain;"')
        ->not->toMatch('/id="media-modal-video"[\s\S]{0,400}?max-width: 95vw !important/');

    expect($viewerCss)
        ->toContain('#media-modal-video-stage.is-adopting:fullscreen')
        ->toMatch('/#media-modal-video-stage\.is-adopting:fullscreen[\s\S]*?height:\s*100vh;/')
        ->toContain('#media-modal-video-stage:fullscreen video');

    expect($videoCss)
        ->toMatch('/#media-modal-video-stage:fullscreen[\s\S]*?outline:\s*none\s*!important;/s')
        ->toMatch('/#media-modal-video:fullscreen[\s\S]*?width:\s*100%\s*!important;/s');
});

it('moves the live feed image into the viewer instead of reloading it', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));
    $css = file_get_contents(resource_path('css/bleep/media/viewer.css'));

    expect($source)
        ->toContain('adoptInlineImage')
        ->toContain('releaseAdoptedImage')
        ->toContain('activeImageAdoption')
        ->toContain('bleep-image-adopted')
        ->toContain('is-ready')
        ->not->toContain('prefetchImage(item.src)');

    expect($css)
        ->toContain('#media-modal-container .bleep-image-adopted')
        ->toContain('.bleep-image-adopted:not(.is-ready)');
});

it('leaves gallery stacks to the stack script', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)->toContain('[data-gallery-stack], [data-gallery-morph]');
});

it('fullscreens the player container and only lends native controls to the iOS video', function () {
    // The player was split into modules; the entry file wires them together.
    $source = collect([
        'js/bleep/posts/media/video.js',
        'js/bleep/posts/media/video/controls/index.js',
        'js/bleep/posts/media/video/controls/fullscreen.js',
    ])->map(fn (string $path) => file_get_contents(resource_path($path)))->implode("\n");

    // The container is the fullscreen surface so the custom bar stays usable.
    // iOS can only fullscreen the <video>, so it falls back to the native player.
    expect($source)->toContain('target.requestFullscreen')
        ->toContain('video.webkitEnterFullscreen')
        ->toContain("video.dataset.customControls === '1'");

    $this->get('/')
        ->assertOk()
        ->assertSee('data-no-autoplay', false)
        ->assertSee('id="media-modal-video"', false);
});

it('drags the image with the pointer before zooming in', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)
        ->toContain('translateX = gesture.startTranslateX + deltaX;')
        ->toContain('translateY = gesture.startTranslateY + deltaY;')
        ->not->toContain('if (scale > 1) {');
});

it('lets a video slide own the arrow keys', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)
        ->toContain("mediaItems[currentIndex]?.type === 'video'")
        ->toContain('return;');
});

it('closes the image viewer with a downward drag', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)
        ->toContain('DRAG_CLOSE_DISTANCE')
        ->toContain('deltaY > DRAG_CLOSE_DISTANCE && Math.abs(deltaY) > Math.abs(deltaX)')
        ->toMatch('/deltaY > DRAG_CLOSE_DISTANCE[\s\S]{0,400}closeModal\(\);/');
});

it('stops image swipes at the first and last slides', function () {
    $source = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($source)
        ->not->toContain('% mediaItems.length')
        ->toContain('if (nextIndex >= 0 && nextIndex < mediaItems.length)')
        ->toContain('if (currentIndex <= 0) return;')
        ->toContain('if (currentIndex >= mediaItems.length - 1) return;');
});
