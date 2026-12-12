<?php

use App\Events\Chat\MessagePinned;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ChatMessageFormatter;
use Illuminate\Support\Facades\Event;

function chatPinConversation(User $owner): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Pin room',
        'is_group' => false,
        'creator_id' => $owner->id,
    ]);

    $conversation->participants()->attach($owner->id, [
        'role' => 'admin',
        'joined_at' => now(),
    ]);

    return $conversation;
}

it('exposes pin and forward metadata on formatted messages', function () {
    $user = User::factory()->create();
    $conversation = chatPinConversation($user);

    $source = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $user->id,
        'body' => 'original',
    ]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $user->id,
        'body' => 'forwarded copy',
        'pinned_at' => now(),
        'pinned_by_id' => $user->id,
        'forwarded_from_message_id' => $source->id,
    ]);

    $formatted = ChatMessageFormatter::format(
        $message->fresh(ChatMessageFormatter::relations()),
        $user->id,
    );

    expect($formatted)
        ->is_pinned->toBeTrue()
        ->forwarded_from_message_id->toBe($source->id)
        ->is_forwarded->toBeTrue()
        ->pinned_by->id->toBe($user->id);
});

it('defaults pin and forward metadata to false', function () {
    $user = User::factory()->create();
    $conversation = chatPinConversation($user);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $user->id,
        'body' => 'plain',
    ]);

    $formatted = ChatMessageFormatter::format(
        $message->fresh(ChatMessageFormatter::relations()),
        $user->id,
    );

    expect($formatted)
        ->is_pinned->toBeFalse()
        ->is_forwarded->toBeFalse()
        ->pinned_by->toBeNull();
});

it('lets a participant pin and unpin a message', function () {
    Event::fake([MessagePinned::class]);

    $owner = User::factory()->create();
    $other = User::factory()->create();
    $conversation = chatPinConversation($owner);
    $conversation->participants()->attach($other->id, ['role' => 'member', 'joined_at' => now()]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'pin me',
    ]);

    $this->actingAs($other)
        ->postJson("/messages/{$message->id}/pin")
        ->assertOk()
        ->assertJsonPath('data.is_pinned', true)
        ->assertJsonPath('data.pinned_by.id', $other->id);

    $message->refresh();
    expect($message->pinned_at)->not->toBeNull();
    expect($message->pinned_by_id)->toBe($other->id);

    Event::assertDispatched(MessagePinned::class, fn (MessagePinned $event) => $event->conversationId === $conversation->id
        && $event->pinned === true
        && $event->message['id'] === $message->id
    );

    $this->actingAs($owner)
        ->deleteJson("/messages/{$message->id}/pin")
        ->assertOk()
        ->assertJsonPath('data.is_pinned', false);

    expect($message->fresh()->pinned_at)->toBeNull();
});

it('rejects pinning from a non participant', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $conversation = chatPinConversation($owner);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'private',
    ]);

    $this->actingAs($outsider)
        ->postJson("/messages/{$message->id}/pin")
        ->assertForbidden();
});

it('refuses to pin a deleted message', function () {
    $owner = User::factory()->create();
    $conversation = chatPinConversation($owner);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'gone',
    ]);
    $message->delete();

    $this->actingAs($owner)
        ->postJson("/messages/{$message->id}/pin")
        ->assertStatus(422);
});

it('caps a conversation at fifty pins', function () {
    $owner = User::factory()->create();
    $conversation = chatPinConversation($owner);

    for ($i = 0; $i < Message::MAX_PINS; $i++) {
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'body' => "pinned {$i}",
            'pinned_at' => now(),
            'pinned_by_id' => $owner->id,
        ]);
    }

    $extra = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'one too many',
    ]);

    $this->actingAs($owner)
        ->postJson("/messages/{$extra->id}/pin")
        ->assertStatus(422);
});

it('clears the pin when a pinned message is deleted', function () {
    $owner = User::factory()->create();
    $conversation = chatPinConversation($owner);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $owner->id,
        'body' => 'delete me',
        'pinned_at' => now(),
        'pinned_by_id' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->deleteJson("/messages/{$message->id}")
        ->assertOk();

    $deleted = Message::withTrashed()->findOrFail($message->id);

    expect($deleted->pinned_at)->toBeNull();
    expect($deleted->pinned_by_id)->toBeNull();
});

it('wires pinned state and selection helpers into the message store', function () {
    $store = file_get_contents(resource_path('js/vue/Chat/store/useMessageStore.js'));

    expect($store)
        ->toContain('pinnedRevisionByConversation')
        ->toContain("listen('.message.pinned'")
        ->toContain('fetchPinnedMessages')
        ->toContain('toggleMessagePin')
        ->toContain('forwardMessages')
        ->toContain('selectionMode')
        ->toContain('selectedMessageIds')
        ->toContain('startMessageSelection')
        ->toContain('toggleMessageSelection')
        ->toContain('clearMessageSelection');
});
