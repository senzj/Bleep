<?php

it('expands a post stack before opening the viewer', function () {
    $script = file_get_contents(resource_path('js/bleep/posts/media/gallery-stack.js'));

    expect($script)
        ->toContain('data-gallery-stack')
        ->toContain('is-expanding')
        ->toContain('bleepOpenMediaViewer')
        ->toContain('prefers-reduced-motion: reduce')
        ->toContain('morphOpen')
        ->toContain('requestAnimationFrame');
});

it('loads the stack script and styles with the media grid', function () {
    $grid = file_get_contents(resource_path('views/components/media/grid.blade.php'));
    $app = file_get_contents(resource_path('css/app.css'));

    expect($grid)->toContain('resources/js/bleep/posts/media/gallery-stack.js');
    expect($app)->toContain("@import './bleep/media/gallery-stack.css';");
});
