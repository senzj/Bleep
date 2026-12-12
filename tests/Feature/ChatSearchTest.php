<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

function searchConversation(User $owner, array $members = []): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Search room',
        'is_group' => true,
        'creator_id' => $owner->id,
    ]);

    $conversation->participants()->attach($owner->id, [
        'role' => 'admin',
        'joined_at' => now(),
    ]);

    foreach ($members as $member) {
        $conversation->participants()->attach($member->id, [
            'role' => 'member',
            'joined_at' => now(),
        ]);
    }

    return $conversation;
}

it('filters the conversation to voice messages', function () {
    $viewer = User::factory()->create();
    $conversation = searchConversation($viewer);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => 'a normal text message',
    ]);

    $voice = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => null,
    ]);
    $voice->mediaItems()->create([
        'media_path' => 'chat/voice/note.webm',
        'media_type' => 'video/webm',
        'media_kind' => 'voice',
        'media_duration' => 12,
    ]);

    $this->actingAs($viewer)
        ->getJson("/chat/conversations/{$conversation->id}/search?type=voice")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $voice->id)
        ->assertJsonPath('data.0.media_kind', 'voice');
});

it('filters voice messages by the date they were sent', function () {
    $viewer = User::factory()->create();
    $conversation = searchConversation($viewer);

    $old = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => null,
    ]);
    $old->mediaItems()->create([
        'media_path' => 'chat/voice/old.webm',
        'media_type' => 'video/webm',
        'media_kind' => 'voice',
    ]);
    $old->created_at = now()->subDays(10);
    $old->save();

    $recent = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => null,
    ]);
    $recent->mediaItems()->create([
        'media_path' => 'chat/voice/recent.webm',
        'media_type' => 'video/webm',
        'media_kind' => 'voice',
    ]);

    $from = now()->subDay()->toDateString();

    $this->actingAs($viewer)
        ->getJson("/chat/conversations/{$conversation->id}/search?type=voice&from={$from}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $recent->id);

    $to = now()->subDays(5)->toDateString();

    $this->actingAs($viewer)
        ->getJson("/chat/conversations/{$conversation->id}/search?type=voice&to={$to}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $old->id);
});

it('matches media file names when the body is empty', function () {
    $viewer = User::factory()->create();
    $conversation = searchConversation($viewer);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => null,
    ]);
    $message->mediaItems()->create([
        'media_path' => 'chat/media/lighthouse-plans.pdf',
        'media_type' => 'application/pdf',
        'media_kind' => 'media',
    ]);

    $this->actingAs($viewer)
        ->getJson("/chat/conversations/{$conversation->id}/search?q=lighthouse")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $message->id);
});

it('returns nothing for an empty search with no filters', function () {
    $viewer = User::factory()->create();
    $conversation = searchConversation($viewer);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $viewer->id,
        'body' => 'anything',
    ]);

    $this->actingAs($viewer)
        ->getJson("/chat/conversations/{$conversation->id}/search")
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
