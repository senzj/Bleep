<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

function chatPinnedConversation(User $owner): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Pinned room',
        'is_group' => false,
        'creator_id' => $owner->id,
    ]);

    $conversation->participants()->attach($owner->id, [
        'role' => 'admin',
        'joined_at' => now(),
    ]);

    return $conversation;
}

it('lists only pinned messages newest pin first', function () {
    $owner = User::factory()->create();
    $conversation = chatPinnedConversation($owner);

    $old = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'old pin',
        'pinned_at' => now()->subHour(),
        'pinned_by_id' => $owner->id,
    ]);

    $new = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'new pin',
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'not pinned',
    ]);

    $this->actingAs($owner)
        ->getJson("/chat/conversations/{$conversation->id}/pinned")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonPath('data.0.is_pinned', true);
});

it('searches pinned messages by term and date', function () {
    $owner = User::factory()->create();
    $conversation = chatPinnedConversation($owner);

    $match = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'lighthouse plans',
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'unrelated',
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->getJson("/chat/conversations/{$conversation->id}/pinned?q=lighthouse")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
});

it('filters pinned messages by media type', function (string $type, string $path, string $mime, string $expectedBody) {
    $owner = User::factory()->create();
    $conversation = chatPinnedConversation($owner);

    $match = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => $expectedBody,
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);
    $match->mediaItems()->create([
        'media_path' => $path,
        'media_type' => $mime,
        'media_kind' => $type === 'voice' ? 'voice' : 'media',
    ]);

    $this->actingAs($owner)
        ->getJson("/chat/conversations/{$conversation->id}/pinned?type={$type}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
})->with([
    'images' => ['images', 'chat/media/photo.jpg', 'image/jpeg', 'photo'],
    'videos' => ['videos', 'chat/media/clip.mp4', 'video/mp4', 'clip'],
    'files' => ['files', 'chat/media/plans.pdf', 'application/pdf', 'plans'],
    'voice' => ['voice', 'chat/voice/note.webm', 'video/webm', 'note'],
]);

it('filters pinned link messages', function () {
    $owner = User::factory()->create();
    $conversation = chatPinnedConversation($owner);

    $match = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'read https://example.com/plans',
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->getJson("/chat/conversations/{$conversation->id}/pinned?type=links")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
});

it('rejects the pinned list for a non participant', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $conversation = chatPinnedConversation($owner);

    $this->actingAs($outsider)
        ->getJson("/chat/conversations/{$conversation->id}/pinned")
        ->assertForbidden();
});
