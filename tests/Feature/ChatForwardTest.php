<?php

use App\Events\Chat\MessageSent;
use App\Models\Bleep;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;

function chatForwardConversation(User $owner, array $members = []): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Forward room',
        'is_group' => $members !== [],
        'creator_id' => $owner->id,
    ]);

    $conversation->participants()->attach($owner->id, ['role' => 'admin', 'joined_at' => now()]);

    foreach ($members as $member) {
        $conversation->participants()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
    }

    return $conversation;
}

it('forwards text, media and shared bleeps without replies or reactions', function () {
    Event::fake([MessageSent::class]);

    $sender = User::factory()->create();
    $source = chatForwardConversation($sender);
    $targetA = chatForwardConversation($sender);
    $targetB = chatForwardConversation($sender);
    $bleep = Bleep::factory()->for($sender)->create();

    $sourceMessage = Message::create([
        'conversation_id' => $source->id,
        'sender_id' => $sender->id,
        'body' => 'forward me',
        'shared_bleep_id' => $bleep->id,
    ]);
    $sourceMessage->mediaItems()->create([
        'media_path' => 'chat/media/forward.jpg',
        'media_type' => 'image/jpeg',
        'media_kind' => 'media',
    ]);
    $sourceMessage->reactions()->create(['user_id' => $sender->id, 'emoji' => '👍']);

    $this->actingAs($sender)
        ->postJson('/messages/forward', [
            'source_conversation_id' => $source->id,
            'message_ids' => [$sourceMessage->id],
            'conversation_ids' => [$targetA->id, $targetB->id],
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data');

    foreach ([$targetA, $targetB] as $target) {
        $copy = $target->messages()->firstOrFail();

        expect($copy->body)->toBe('forward me');
        expect($copy->forwarded_from_message_id)->toBe($sourceMessage->id);
        expect($copy->shared_bleep_id)->toBe($bleep->id);
        expect($copy->reply_to_id)->toBeNull();
        expect($copy->mediaItems)->toHaveCount(1);
        expect($copy->reactions)->toHaveCount(0);
        expect($copy->mediaItems->first()->media_path)->toBe('chat/media/forward.jpg');
    }

    Event::assertDispatchedTimes(MessageSent::class, 2);
});

it('rejects more than twenty three target conversations', function () {
    $sender = User::factory()->create();
    $source = chatForwardConversation($sender);
    $targets = collect(range(1, 24))->map(fn () => chatForwardConversation($sender)->id)->all();

    $message = Message::create([
        'conversation_id' => $source->id,
        'sender_id' => $sender->id,
        'body' => 'too many',
    ]);

    $this->actingAs($sender)
        ->postJson('/messages/forward', [
            'source_conversation_id' => $source->id,
            'message_ids' => [$message->id],
            'conversation_ids' => $targets,
        ])
        ->assertStatus(422);
});

it('rejects a non participant source or target', function () {
    $sender = User::factory()->create();
    $outsider = User::factory()->create();
    $source = chatForwardConversation($outsider);
    $target = chatForwardConversation($outsider);

    $message = Message::create([
        'conversation_id' => $source->id,
        'sender_id' => $outsider->id,
        'body' => 'not yours',
    ]);

    $this->actingAs($sender)
        ->postJson('/messages/forward', [
            'source_conversation_id' => $source->id,
            'message_ids' => [$message->id],
            'conversation_ids' => [$target->id],
        ])
        ->assertForbidden();
});

it('rejects forwarding a deleted message', function () {
    $sender = User::factory()->create();
    $source = chatForwardConversation($sender);
    $target = chatForwardConversation($sender);

    $message = Message::create([
        'conversation_id' => $source->id,
        'sender_id' => $sender->id,
        'body' => 'gone',
    ]);
    $message->delete();

    $this->actingAs($sender)
        ->postJson('/messages/forward', [
            'source_conversation_id' => $source->id,
            'message_ids' => [$message->id],
            'conversation_ids' => [$target->id],
        ])
        ->assertStatus(422);
});

it('respects a block in a direct target conversation', function () {
    $sender = User::factory()->create();
    $blocked = User::factory()->create();
    $source = chatForwardConversation($sender);

    $target = Conversation::create([
        'name' => null,
        'is_group' => false,
        'creator_id' => $blocked->id,
    ]);
    $target->participants()->attach($blocked->id, ['role' => 'admin', 'joined_at' => now()]);
    $target->participants()->attach($sender->id, ['role' => 'member', 'joined_at' => now()]);

    $blocked->blockedUsers()->create(['blocked_id' => $sender->id]);

    $message = Message::create([
        'conversation_id' => $source->id,
        'sender_id' => $sender->id,
        'body' => 'blocked forward',
    ]);

    $this->actingAs($sender)
        ->postJson('/messages/forward', [
            'source_conversation_id' => $source->id,
            'message_ids' => [$message->id],
            'conversation_ids' => [$target->id],
        ])
        ->assertForbidden();
});
