<?php

use App\Models\Bleep;
use App\Models\User;

it('uses theme-aware colors for comment and repost actions', function () {
    $footer = file_get_contents(resource_path('views/components/bleepfooter.blade.php'));

    expect($footer)
        ->toContain('comment-btn')
        ->toContain('text-base-content/70')
        ->toContain('repost-btn')
        ->toContain('dark:text-green-500')
        ->not->toContain('text-gray-500');
});

it('renders the footer actions with a readable resting color', function () {
    $viewer = User::factory()->create(['profile_picture' => null]);
    $bleep = Bleep::factory()->create(['is_anonymous' => false]);

    $this->actingAs($viewer)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('text-base-content/70', false);
});
