<?php

use App\Models\Bleep;
use App\Models\User;

/**
 * NSFW content is available to everyone. Visitors get the same post surface as
 * members, with the normal NSFW cover instead of a blocking age check.
 */
it('starts guests with NSFW media hidden and covered', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('data-show-nsfw="0"', false)
        ->assertSee('data-blur-nsfw="1"', false);
});

it('shows NSFW posts to guests without an age gate', function () {
    $bleep = Bleep::factory()->nsfw()->create([
        'is_anonymous' => false,
    ]);

    $this->get("/bleeps/{$bleep->id}")
        ->assertOk()
        ->assertDontSee('data-nsfw-age-gate', false)
        ->assertDontSee('Sensitive content warning')
        ->assertSee('data-bleep-card="'.$bleep->id.'"', false);
});

it('shows NSFW cards in the guest feed', function () {
    $bleep = Bleep::factory()->nsfw()->create([
        'message' => 'Guest feed NSFW card',
        'is_anonymous' => false,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('data-bleep-card="'.$bleep->id.'"', false)
        ->assertSee('nsfw-placeholder', false)
        ->assertSee('This Bleep is marked as', false)
        ->assertSee('nsfw-reveal-btn', false);
});

it('shows NSFW cards to members who opted in', function () {
    $viewer = User::factory()->create();
    $viewer->getPreferences()->forceFill(['show_nsfw' => true])->save();

    $bleep = Bleep::factory()->nsfw()->create([
        'message' => 'Member feed NSFW card',
        'is_anonymous' => false,
    ]);

    $this->actingAs($viewer)
        ->get('/')
        ->assertOk()
        ->assertSee('data-bleep-card="'.$bleep->id.'"', false);
});

it('skips the age gate for signed-in viewers who opted into unblurred NSFW media', function () {
    $viewer = User::factory()->create(['age_confirmed_at' => now()]);

    $viewer->getPreferences()->forceFill([
        'show_nsfw' => true,
        'blur_nsfw_media' => false,
    ])->save();

    $bleep = Bleep::factory()->for($viewer)->nsfw()->create([
        'is_anonymous' => false,
    ]);

    $this->actingAs($viewer)
        ->get("/bleeps/{$bleep->id}")
        ->assertOk()
        ->assertDontSee('data-nsfw-age-gate', false);
});

it('skips the age gate for signed-in viewers even when NSFW media is blurred', function () {
    $viewer = User::factory()->create(['age_confirmed_at' => now()]);

    $viewer->getPreferences()->forceFill([
        'show_nsfw' => true,
        'blur_nsfw_media' => true,
    ])->save();

    $bleep = Bleep::factory()->for($viewer)->nsfw()->create([
        'is_anonymous' => false,
    ]);

    $this->actingAs($viewer)
        ->get("/bleeps/{$bleep->id}")
        ->assertOk()
        ->assertDontSee('data-nsfw-age-gate', false);
});

it('skips the age gate for signed-in viewers who have not confirmed their age', function () {
    $viewer = User::factory()->create(['age_confirmed_at' => null]);

    $viewer->getPreferences()->forceFill([
        'show_nsfw' => true,
        'blur_nsfw_media' => false,
    ])->save();

    $bleep = Bleep::factory()->for($viewer)->nsfw()->create([
        'is_anonymous' => false,
    ]);

    $this->actingAs($viewer)
        ->get("/bleeps/{$bleep->id}")
        ->assertOk()
        ->assertDontSee('data-nsfw-age-gate', false);
});
