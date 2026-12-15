<?php

use App\Models\Bleep;
use App\Models\BleepMedia;
use App\Models\User;

/**
 * Create a bleep with the given media types and return it.
 *
 * @param  array<int, string>  $types
 */
function bleepGallery(array $types, string $message): Bleep
{
    $user = User::factory()->create(['profile_picture' => null]);

    $bleep = Bleep::factory()->create([
        'user_id' => $user->id,
        'message' => $message,
        'is_anonymous' => false,
        'is_nsfw' => false,
    ]);

    foreach ($types as $index => $type) {
        $extension = $type === 'video' ? 'mp4' : 'jpg';

        BleepMedia::create([
            'bleep_id' => $bleep->id,
            'path' => "bleep/{$bleep->id}/media-{$index}.{$extension}",
            'type' => $type,
            'original_name' => "media-{$index}.{$extension}",
            'mime_type' => $type === 'video' ? 'video/mp4' : 'image/jpeg',
            'size' => 1024,
        ]);
    }

    return $bleep;
}

it('stacks a two-video gallery on phones', function () {
    $bleep = bleepGallery(['video', 'video'], 'Two videos');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('grid-cols-1 sm:grid-cols-2', false)
        ->assertSee('h-64 sm:h-full', false);
});

it('stacks a three-video gallery and keeps the tall desktop tile', function () {
    $bleep = bleepGallery(['video', 'video', 'video'], 'Three videos');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('sm:grid-rows-2', false)
        ->assertSee('sm:col-span-1 sm:row-span-2', false);
});

it('stacks a four-video gallery on phones', function () {
    $bleep = bleepGallery(['video', 'video', 'video', 'video'], 'Four videos');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('grid-cols-1 sm:grid-cols-2', false)
        ->assertSee('h-64 sm:h-full', false);
});

it('keeps the compact grid for image-only galleries', function () {
    $bleep = bleepGallery(['image', 'image'], 'Two images');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('h-72 grid-cols-2', false)
        ->assertDontSee('grid-cols-1 sm:grid-cols-2', false);
});

it('keeps image-only larger galleries in a grid instead of a stack', function () {
    $bleep = bleepGallery(['image', 'image', 'image', 'image', 'image'], 'Five images');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertDontSee('data-gallery-stack', false)
        ->assertDontSee('media-stack__card', false)
        ->assertSee('h-72 grid-cols-2', false)
        ->assertSee('data-media-overflow', false);
});

it('keeps the grid when a larger gallery contains video', function () {
    $bleep = bleepGallery(['image', 'video', 'image', 'image', 'image'], 'Mixed gallery');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertDontSee('data-gallery-stack', false)
        ->assertSee('grid-cols-1 sm:grid-cols-2', false)
        ->assertSee('data-media-overflow', false);
});

it('marks small image galleries for the morph transition', function () {
    $bleep = bleepGallery(['image', 'image', 'image'], 'Three images');

    $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('data-gallery-morph', false);
});
