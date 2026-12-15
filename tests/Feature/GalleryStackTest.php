<?php

it('morphs small post galleries before opening the viewer', function () {
    $script = file_get_contents(resource_path('js/bleep/posts/media/gallery-stack.js'));

    expect($script)
        ->toContain('data-gallery-morph')
        ->toContain('bleepOpenMediaViewer')
        ->toContain('prefers-reduced-motion: reduce')
        ->toContain('morphOpen')
        ->toContain('requestAnimationFrame')
        ->not->toContain('data-gallery-stack')
        ->not->toContain('is-expanding');
});

it('does not load stacked post gallery styles with the media grid', function () {
    $grid = file_get_contents(resource_path('views/components/media/grid.blade.php'));
    $app = file_get_contents(resource_path('css/app.css'));

    expect($grid)
        ->toContain('resources/js/bleep/posts/media/gallery-stack.js')
        ->not->toContain('data-gallery-stack')
        ->not->toContain('media-stack');
    expect($app)->not->toContain('gallery-stack.css');
});
