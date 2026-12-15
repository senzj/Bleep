<?php

it('loads the cropper script and styles wherever the crop modal is rendered', function () {
    $modal = file_get_contents(resource_path('views/components/modals/profile/crop.blade.php'));

    expect($modal)
        ->toContain("'resources/js/profile/profile-crop.js'")
        ->toContain("'resources/css/profile-crop.css'")
        ->not->toContain("'resources/js/bleep/posts/media/lazyload.js'");
});

it('renders the crop modal on the sign-up page', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('id="cropper_modal"', false)
        ->assertSee('id="cropper_container"', false)
        ->assertSee('id="profile_picture_input"', false);
});

it('keeps the crop area square and inside the viewport on mobile and desktop', function () {
    $css = file_get_contents(resource_path('css/profile-crop.css'));
    $modal = file_get_contents(resource_path('views/components/modals/profile/crop.blade.php'));

    expect($css)
        ->toContain('width: min(100%, 50vh);')
        ->toContain('margin-inline: auto;')
        ->toContain('aspect-ratio: 1 / 1;')
        ->not->toContain('#profile_picture_preview {'."\n    display: block;");

    expect($modal)
        ->toContain('id="cropper_container" class="relative w-full aspect-square')
        ->not->toContain('min-h-[320px]')
        ->not->toContain('min-h-[380px]')
        ->not->toContain('min-h-[420px]');
});

it('sizes the crop from the layout box so the modal transition cannot shrink it', function () {
    $source = file_get_contents(resource_path('js/profile/profile-crop.js'));

    expect($source)
        ->toContain('function containerSize()')
        ->toContain('return Math.min(cropperContainer.clientWidth, cropperContainer.clientHeight);')
        ->toContain('const size = containerSize();');
});
