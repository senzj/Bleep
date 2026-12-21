<?php

use App\Models\Bleep;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('redirects guests to login when creating a bleep', function () {
    $this->post('/bleeps', ['message' => 'Guest bleep'])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('bleeps', 0);
});

it('allows authenticated users to create a bleep', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/bleeps', ['message' => 'My first bleep'])
        ->assertRedirect('/');

    $this->assertDatabaseHas('bleeps', [
        'user_id' => $user->id,
        'message' => 'My first bleep',
    ]);
});

it('accepts poetry-length bleeps up to the extended limit', function () {
    expect(Bleep::MAX_MESSAGE_LENGTH)->toBe(50000);

    $user = User::factory()->create();
    $message = rtrim(substr(
        str_repeat('A long line of poetry. ', 3000),
        0,
        Bleep::MAX_MESSAGE_LENGTH,
    ));

    $this->actingAs($user)
        ->postJson('/bleeps', ['message' => $message])
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseHas('bleeps', [
        'user_id' => $user->id,
        'message' => $message,
    ]);
});

it('rejects bleeps longer than the extended limit', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/bleeps', ['message' => str_repeat('a', Bleep::MAX_MESSAGE_LENGTH + 1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');
});

it('shows the bleep character limit in the composer', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertSee('id="bleep-char-count"', false)
        ->assertSee('/'.Bleep::MAX_MESSAGE_LENGTH, false);
});

it('returns the rendered card and undo url for ajax posts', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/bleeps', ['message' => 'Async bleep'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['bleep_id', 'html', 'undo_url']);

    expect($response->json('html'))->toContain('Async bleep')
        ->and($response->json('undo_url'))->toContain('/bleeps/'.$response->json('bleep_id'));
});

it('prevents users from deleting another users bleep', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $bleep = Bleep::factory()->for($owner)->create();

    $this->actingAs($otherUser)
        ->delete("/bleeps/{$bleep->id}/delete")
        ->assertForbidden();

    $this->assertNotSoftDeleted('bleeps', ['id' => $bleep->id]);
});

it('allows owners to soft delete their own bleep', function () {
    $owner = User::factory()->create();
    $bleep = Bleep::factory()->for($owner)->create(['created_at' => now()]);

    $this->actingAs($owner)
        ->delete("/bleeps/{$bleep->id}/delete")
        ->assertRedirect();

    $this->assertSoftDeleted('bleeps', ['id' => $bleep->id]);
    $this->assertDatabaseHas('bleeps', [
        'id' => $bleep->id,
        'deleted_by_author' => true,
    ]);
});

it('lets owners edit a bleep inside the ten minute window', function () {
    $owner = User::factory()->create();
    $bleep = Bleep::factory()->for($owner)->create([
        'message' => 'Original bleep',
        'created_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($owner)
        ->put("/bleeps/{$bleep->id}/update", ['message' => 'Edited bleep'])
        ->assertRedirect();

    expect($bleep->fresh()->message)->toBe('Edited bleep');
});

it('lets owners edit a bleep after the edit window closes', function () {
    $owner = User::factory()->create();
    $bleep = Bleep::factory()->for($owner)->create([
        'message' => 'Original bleep',
        'created_at' => now()->subMinutes(11),
    ]);

    $this->actingAs($owner)
        ->put("/bleeps/{$bleep->id}/update", ['message' => 'Edited bleep'])
        ->assertRedirect();

    expect($bleep->fresh()->message)->toBe('Edited bleep');
});

it('lets owners delete a bleep after one week', function () {
    $owner = User::factory()->create();
    $bleep = Bleep::factory()->for($owner)->create([
        'created_at' => now()->subDays(8),
    ]);

    $this->actingAs($owner)
        ->delete("/bleeps/{$bleep->id}/delete")
        ->assertRedirect();

    $this->assertSoftDeleted('bleeps', ['id' => $bleep->id]);
});

it('accepts up to nine media files on a bleep', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $media = collect(range(1, 9))
        ->map(fn (int $index) => UploadedFile::fake()->image("photo-{$index}.jpg"))
        ->all();

    $this->actingAs($user)
        ->postJson('/bleeps', [
            'message' => 'Nine photos at once.',
            'media' => $media,
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Bleep::sole()->media()->count())->toBe(9);
});

it('rejects more than nine media files on a bleep', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $media = collect(range(1, 10))
        ->map(fn (int $index) => UploadedFile::fake()->image("photo-{$index}.jpg"))
        ->all();

    $this->actingAs($user)
        ->postJson('/bleeps', [
            'message' => 'Ten photos is too many.',
            'media' => $media,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['media']);

    expect(Bleep::count())->toBe(0);
});

it('renders the admin role badge and verified badge on a bleep', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_verified' => true,
    ]);
    $bleep = Bleep::factory()->for($admin)->create([
        'message' => 'Admin bleep',
        'is_anonymous' => false,
    ]);

    $this->actingAs($admin)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('data-bleep-badges="'.$bleep->id.'"', false)
        ->assertSee('data-role-badge', false)
        ->assertSee('data-lucide="sparkles"', false)
        ->assertSee('data-lucide="badge-check"', false)
        ->assertSee('role-tooltip', false)
        ->assertSee('text-amber-500', false)
        ->assertSee('Admin', false);
});

it('renders the moderator sparkle badge', function () {
    $moderator = User::factory()->create(['role' => 'moderator']);
    $bleep = Bleep::factory()->for($moderator)->create([
        'message' => 'Moderator bleep',
        'is_anonymous' => false,
    ]);

    $this->actingAs($moderator)
        ->get(route('post', ['id' => $bleep->id]))
        ->assertOk()
        ->assertSee('data-lucide="sparkles"', false)
        ->assertSee('text-sky-500', false)
        ->assertSee('Moderator', false);
});

it('returns the same server-rendered badge markup when a bleep is edited', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_verified' => true,
    ]);
    $bleep = Bleep::factory()->for($admin)->create([
        'message' => 'Before edit',
        'is_anonymous' => false,
    ]);

    $response = $this->actingAs($admin)
        ->putJson("/bleeps/{$bleep->id}/update", ['message' => 'After edit'])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($response->json('bleep.badges_html'))
        ->toContain('data-bleep-badges="'.$bleep->id.'"')
        ->toContain('data-role-badge')
        ->toContain('data-lucide="sparkles"')
        ->toContain('data-lucide="badge-check"')
        ->not->toContain('ADMIN');
});

it('omits the role badge markup for anonymous bleeps', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'is_verified' => true,
    ]);
    $bleep = Bleep::factory()->for($admin)->create([
        'message' => 'Anonymous edit',
        'is_anonymous' => true,
    ]);

    $response = $this->actingAs($admin)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Anonymous edit',
            'is_anonymous' => true,
        ])
        ->assertOk();

    expect($response->json('bleep.badges_html'))->toBe('');
});

it('renders the role badge on a profile page', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $viewer = User::factory()->create();

    $this->actingAs($viewer)
        ->get(route('user.profile', ['username' => $admin->username]))
        ->assertOk()
        ->assertSee('data-role-badge', false)
        ->assertSee('data-lucide="sparkles"', false)
        ->assertSee('role-tooltip', false)
        ->assertSee('Admin', false);
});
