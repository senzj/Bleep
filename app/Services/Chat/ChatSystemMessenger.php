<?php

namespace App\Services\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Events\Chat\MessageDelivered;
use App\Events\Chat\MessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Broadcasting\BroadcastGateway;

/**
 * Posts a typed system event into a conversation and fans it out over the
 * same channels as a normal message. The stored body stays plain language so
 * sidebar previews and push notifications work without nicknames; the client
 * recomposes the visible line from `system_event` and the actor.
 */
class ChatSystemMessenger
{
    public function __construct(private BroadcastGateway $broadcasts) {}

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function post(Conversation $conversation, User $actor, string $event, string $body, array $meta = []): array
    {
        $message = $conversation->messages()->create([
            'sender_id' => $actor->id,
            'type' => 'system',
            'system_event' => $event,
            'system_meta' => $meta + ['actor_id' => $actor->id],
            'body' => $body,
        ]);

        $conversation->update(['last_message_at' => now()]);

        $payload = ChatMessageFormatter::format(
            $message->fresh(ChatMessageFormatter::relations()),
            $actor->id,
        );

        $this->broadcasts->dispatch(new MessageSent($conversation->id, $payload), toOthers: true);

        $activeParticipantIds = $conversation->activeParticipantIds(
            $conversation->participants()->get(),
        );

        foreach (collect($activeParticipantIds)->reject(fn ($id) => (int) $id === (int) $actor->id) as $recipientId) {
            $this->broadcasts->dispatch(new MessageDelivered((int) $recipientId, $conversation->id, $payload));
        }

        foreach ($activeParticipantIds as $participantId) {
            $this->broadcasts->dispatch(new ConversationUpdated((int) $participantId, $conversation->id));
        }

        return $payload;
    }
}
