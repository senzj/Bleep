<?php

namespace App\Http\Controllers\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Events\Chat\MessageDelivered;
use App\Events\Chat\MessageSent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ForwardMessagesRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use App\Services\Broadcasting\BroadcastGateway;
use App\Services\Chat\ChatMessageFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MessageForwardController extends Controller
{
    public function __construct(private BroadcastGateway $broadcasts) {}

    public function store(ForwardMessagesRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $source = Conversation::findOrFail($validated['source_conversation_id']);

        abort_unless($source->hasAccessFor($user), 403);

        $targets = Conversation::query()
            ->whereIn('id', $validated['conversation_ids'])
            ->get();

        foreach ($targets as $target) {
            abort_unless($target->hasAccessFor($user), 403);

            $this->assertDirectConversationAllowed($target, $user);
        }

        $sourceMessages = Message::query()
            ->where('conversation_id', $source->id)
            ->whereIn('id', $validated['message_ids'])
            ->whereNull('deleted_at')
            ->with(['mediaItems', 'sharedBleep'])
            ->get();

        abort_if(
            $sourceMessages->count() !== count($validated['message_ids']),
            422,
            'One or more messages can no longer be forwarded.',
        );

        /** @var Collection<int, array{message: Message, conversation: Conversation}> $copies */
        $copies = DB::transaction(function () use ($targets, $sourceMessages, $user) {
            $copies = collect();

            foreach ($targets as $target) {
                foreach ($sourceMessages as $sourceMessage) {
                    $copy = Message::create([
                        'conversation_id' => $target->id,
                        'sender_id' => $user->id,
                        'body' => $sourceMessage->body,
                        'shared_bleep_id' => $sourceMessage->shared_bleep_id,
                        'forwarded_from_message_id' => $sourceMessage->id,
                    ]);

                    foreach ($sourceMessage->mediaItems as $mediaItem) {
                        $copy->mediaItems()->create([
                            'media_path' => $mediaItem->media_path,
                            'media_type' => $mediaItem->media_type,
                            'media_kind' => $mediaItem->media_kind,
                            'media_duration' => $mediaItem->media_duration,
                            'media_metadata' => $mediaItem->media_metadata,
                            'content_hash' => $mediaItem->content_hash,
                        ]);
                    }

                    $now = now();
                    $rows = collect($target->activeParticipantIds($target->participants()->get()))
                        ->map(function ($participantId) use ($copy, $user, $now) {
                            $isSender = (int) $participantId === (int) $user->id;

                            return [
                                'message_id' => $copy->id,
                                'user_id' => $participantId,
                                'delivered_at' => $now,
                                'read_at' => $isSender ? $now : null,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        })->all();

                    MessageDelivery::insert($rows);

                    $target->participants()->updateExistingPivot($user->id, [
                        'last_read_at' => $now,
                    ]);

                    $target->update(['last_message_at' => $copy->created_at]);

                    $copies->push([
                        'message' => $copy->fresh(ChatMessageFormatter::relations()),
                        'conversation' => $target,
                    ]);
                }
            }

            return $copies;
        });

        $formatted = $copies
            ->map(fn (array $entry) => ChatMessageFormatter::format($entry['message'], $user->id))
            ->values();

        foreach ($copies as $index => $entry) {
            $payload = $formatted[$index];
            $conversation = $entry['conversation'];

            $this->broadcasts->dispatch(new MessageSent((int) $conversation->id, $payload), toOthers: true);

            $recipientIds = collect($conversation->activeParticipantIds(
                $conversation->participants()->get(),
            ))->reject(fn ($id) => (int) $id === (int) $user->id);

            foreach ($recipientIds as $recipientId) {
                $this->broadcasts->dispatch(new MessageDelivered((int) $recipientId, (int) $conversation->id, $payload));
                $this->broadcasts->dispatch(new ConversationUpdated((int) $recipientId, (int) $conversation->id));
            }
        }

        return response()->json(['data' => $formatted], 201);
    }

    private function assertDirectConversationAllowed(Conversation $conversation, User $user): void
    {
        if ($conversation->is_group) {
            return;
        }

        $otherId = collect($conversation->directParticipantIds())
            ->reject(fn ($id) => (int) $id === (int) $user->id)
            ->first();

        $other = $otherId ? User::find($otherId) : null;

        abort_if($other && $user->isBlockedOrHasBlocked($other), 403, 'Messaging is unavailable due to a block relationship.');
    }
}
