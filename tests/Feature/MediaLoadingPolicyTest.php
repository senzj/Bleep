<?php

use App\Models\Bleep;
use App\Models\BleepMedia;
use App\Models\User;

/*
 * Media is only fetched when the viewer can actually see it. The markup is the
 * contract the loaders rely on:
 *
 *  - every tile carries its URL in data-src / data-media-src, never in src, so
 *    the browser does not start a request while the HTML is parsed;
 *  - NSFW tiles use data-media-src and stay covered until the viewer presses
 *    View;
 *  - feed videos are loaded one at a time by video/queue.js, which needs the
 *    deferred <source> and preload="metadata".
 *
 * These assertions keep a template change from quietly re-introducing the
 * "fetch every video on the page" behaviour.
 */

/**
 * @param  array<int, string>  $types
 */
function mediaPolicyBleep(array $types, bool $isNsfw): Bleep
{
    $user = User::factory()->create(['profile_picture' => null]);

    $bleep = Bleep::factory()->create([
        'user_id' => $user->id,
        'message' => 'Media loading policy',
        'is_anonymous' => false,
        'is_nsfw' => $isNsfw,
    ]);

    foreach ($types as $index => $type) {
        $extension = $type === 'video' ? 'mp4' : 'jpg';

        BleepMedia::create([
            'bleep_id' => $bleep->id,
            'path' => "bleep/{$bleep->id}/policy-{$index}.{$extension}",
            'type' => $type,
            'original_name' => "policy-{$index}.{$extension}",
            'mime_type' => $type === 'video' ? 'video/mp4' : 'image/jpeg',
            'size' => 2048,
        ]);
    }

    return $bleep;
}

/** A tag that actually points the browser at the thumbnail. */
const EAGER_THUMB = '/<(?:img|source)\b[^>]*\ssrc="http:\/\/localhost\/media\/image/';

it('defers a feed video source until the video is in view', function () {
    $bleep = mediaPolicyBleep(['video'], false);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]));

    $response->assertOk()
        ->assertSee('<source data-src="', false)
        ->assertSee('preload="metadata"', false);

    expect($response->getContent())->not->toMatch('/<source\b[^>]*\ssrc=/');
});

it('keeps NSFW video sources covered until the viewer reveals them', function () {
    $bleep = mediaPolicyBleep(['video'], true);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]));

    $response->assertOk()->assertSee('<source data-media-src="', false);

    expect($response->getContent())->not->toMatch('/<source\b[^>]*\ssrc=/');
});

it('still defers NSFW media when the viewer turned blurring off', function () {
    $viewer = User::factory()->create(['profile_picture' => null]);
    $viewer->getPreferences()->forceFill([
        'show_nsfw' => true,
        'blur_nsfw_media' => false,
    ])->save();

    $bleep = mediaPolicyBleep(['video', 'image'], true);

    $response = $this->actingAs($viewer)
        ->get(route('post', ['id' => $bleep->id]));

    $response->assertOk()
        ->assertSee('<source data-media-src="', false)
        ->assertSee('data-media-src="http://localhost/media/image/thumb/', false);

    expect($response->getContent())
        ->not->toMatch('/<source\b[^>]*\ssrc=/')
        ->not->toMatch(EAGER_THUMB);
});

it('defers a normal image source too', function () {
    $bleep = mediaPolicyBleep(['image'], false);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('post', ['id' => $bleep->id]));

    $response->assertOk()
        ->assertSee('data-src="http://localhost/media/image/thumb/', false);

    expect($response->getContent())->not->toMatch(EAGER_THUMB);
});

it('exposes the upload limits the chunked uploader reads', function () {
    $this->actingAs(User::factory()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('<meta name="base_url" content="'.url('').'">', false)
        ->assertSee('<meta name="media-chunked-threshold"', false)
        ->assertSee('<meta name="media-chunk-size"', false)
        ->assertSee('<meta name="media-max-file-size"', false);
});
