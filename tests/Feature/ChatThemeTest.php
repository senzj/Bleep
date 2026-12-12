<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

function themePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'background' => [
            'type' => 'gradient',
            'gradient' => ['angle' => 135, 'from' => '#fef3c7', 'to' => '#f5d0a9'],
        ],
        'bubbleStyle' => 'mint',
    ], $overrides);
}

function themeConversation(User $a, User $b): Conversation
{
    $conversation = Conversation::create(['is_group' => false, 'creator_id' => $a->id]);
    $conversation->participants()->attach([$a->id, $b->id]);

    return $conversation;
}

it('saves a personal theme and posts a system notice', function () {
    Event::fake();
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $conversation = themeConversation($alice, $bob);

    $this->actingAs($alice)
        ->postJson('/chat/theme', ['theme' => themePayload(), 'conversation_id' => $conversation->id])
        ->assertOk()
        ->assertJsonPath('data.bubbleStyle', 'mint');

    expect($alice->fresh()->getPreferences()->chat_theme['background']['type'])->toBe('gradient');

    $notice = Message::where('conversation_id', $conversation->id)->latest('id')->first();
    expect($notice->type)->toBe('system')
        ->and($notice->system_event)->toBe('theme.personal');
});

it('returns the saved personal theme', function () {
    $user = User::factory()->create();
    $user->getPreferences()->update(['chat_theme' => themePayload()]);

    $this->actingAs($user)
        ->getJson('/chat/theme')
        ->assertOk()
        ->assertJsonPath('data.bubbleStyle', 'mint');
});

it('rejects an invalid theme document', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/chat/theme', ['theme' => themePayload(['bubbleStyle' => 'neon'])])
        ->assertUnprocessable();
});

it('lets only a group admin apply a shared theme', function () {
    Event::fake();
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $conversation = Conversation::create(['name' => 'Crew', 'is_group' => true, 'creator_id' => $admin->id]);
    $conversation->participants()->attach($admin->id, ['role' => 'admin']);
    $conversation->participants()->attach($member->id, ['role' => 'member']);

    $this->actingAs($member)
        ->postJson("/chat/conversations/{$conversation->id}/theme", ['theme' => themePayload()])
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson("/chat/conversations/{$conversation->id}/theme", ['theme' => themePayload()])
        ->assertOk();

    $conversation->refresh();
    expect($conversation->shared_theme['bubbleStyle'])->toBe('mint')
        ->and($conversation->shared_theme_set_by)->toBe($admin->id);

    expect(Message::where('system_event', 'theme.shared')->count())->toBe(1);
});

it('lets a member opt out of the shared theme', function () {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $conversation = Conversation::create(['name' => 'Crew', 'is_group' => true, 'creator_id' => $admin->id]);
    $conversation->participants()->attach($admin->id, ['role' => 'admin']);
    $conversation->participants()->attach($member->id, ['role' => 'member', 'theme_opt_out' => false]);

    $this->actingAs($member)
        ->postJson("/chat/conversations/{$conversation->id}/theme/opt-out", ['opt_out' => true])
        ->assertOk();

    expect((bool) $conversation->participants()->where('users.id', $member->id)->first()->pivot->theme_opt_out)->toBeTrue();
});

it('uploads a theme background under the user folder', function () {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/chat/theme/background', [
            'image' => UploadedFile::fake()->image('bg.jpg', 800, 1200),
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonStructure(['path', 'url']);

    expect(Storage::disk('public')->allFiles('theme-backgrounds/'.$user->id))->toHaveCount(1);
});

it('returns a participants personal theme for copying', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $conversation = themeConversation($alice, $bob);
    $bob->getPreferences()->update(['chat_theme' => themePayload()]);

    $this->actingAs($alice)
        ->getJson("/chat/conversations/{$conversation->id}/members/{$bob->id}/theme")
        ->assertOk()
        ->assertJsonPath('data.bubbleStyle', 'mint');
});

it('does not expose a theme from someone outside the conversation', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $outsider = User::factory()->create();
    $conversation = themeConversation($alice, $bob);

    $this->actingAs($alice)
        ->getJson("/chat/conversations/{$conversation->id}/members/{$outsider->id}/theme")
        ->assertNotFound();
});

it('posts a shareable theme card', function () {
    Event::fake();
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $conversation = themeConversation($alice, $bob);
    $alice->getPreferences()->update(['chat_theme' => themePayload()]);

    $this->actingAs($alice)
        ->postJson("/chat/conversations/{$conversation->id}/theme/share")
        ->assertOk()
        ->assertJsonPath('message.system_event', 'theme.share');
});
