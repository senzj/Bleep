<?php

use App\Models\Bleep;
use App\Models\User;

/*
 * The like button is painted optimistically by resources/js/bleep/posts/like.js.
 * That script keys off the `like-btn` class, the `text-red-600` liked class and
 * the `.heart-icon` child, so those are a contract between the markup and the
 * broken-heart hover state. These assertions keep that contract from drifting
 * silently when the footer markup changes.
 */
it('renders the like control contract used by the optimistic icon', function () {
    $viewer = User::factory()->create(['profile_picture' => null]);
    $bleep = Bleep::factory()->create(['is_anonymous' => false]);

    $this->actingAs($viewer)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('like-btn', false)
        ->assertSee('heart-icon', false)
        ->assertSee('data-bleep-id="'.$bleep->id.'"', false)
        ->assertSee('aria-pressed="false"', false)
        ->assertDontSee('like-btn text-red-600', false);

    $this->actingAs($viewer)
        ->postJson("/bleeps/{$bleep->id}/like")
        ->assertOk()
        ->assertJson(['liked' => true]);

    $this->actingAs($viewer)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('like-btn text-red-600', false)
        ->assertSee('aria-pressed="true"', false);
});

it('shows unlike with a broken heart while hovering a liked post', function () {
    $viewer = User::factory()->create(['profile_picture' => null]);
    $bleep = Bleep::factory()->create(['is_anonymous' => false]);

    // Both icons are rendered up front; CSS decides which one is visible so the
    // swap never depends on re-running Lucide inside the Vue app.
    $this->actingAs($viewer)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('heart-icon', false)
        ->assertSee('heart-icon-broken', false)
        ->assertSee('data-lucide="heart-crack"', false);

    $css = file_get_contents(resource_path('css/bleep/feed.css'));
    expect($css)
        ->toContain('.heart-icon-broken')
        ->toContain('.like-btn.text-red-600:hover .heart-icon')
        ->toContain('display: none')
        ->toContain('display: inline-block');

    $source = file_get_contents(resource_path('js/bleep/posts/like.js'));
    expect($source)
        ->toContain('syncLikeHover')
        ->toContain("'Unlike'")
        ->toContain('pointerover')
        ->toContain('pointerout')
        ->not->toContain("setAttribute('data-lucide'");
});
