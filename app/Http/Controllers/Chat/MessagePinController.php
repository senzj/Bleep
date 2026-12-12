<?php

namespace App\Http\Controllers\Chat;

use App\Events\Chat\MessagePinned;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Broadcasting\BroadcastGateway;
use App\Services\Chat\ChatMessageFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MessagePinController extends Controller
{
    public function __construct(private BroadcastGateway $broadcasts) {}

    public function store(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();

        $this->assertParticipant($message, $user);

        abort_if($message->trashed(), 422, 'Cannot pin a deleted message.');

        if ($message->pinned_at !== null) {
            return response()->json([
                'data' => ChatMessageFormatter::format(
                    $message->fresh(ChatMessageFormatter::relations()),
                    $user->id,
                ),
            ]);
        }

        $payload = DB::transaction(function () use ($message, $user) {
            $conversation = Conversation::query()
                ->lockForUpdate()
                ->findOrFail($message->conversation_id);

            $pinCount = $conversation->messages()
                ->whereNotNull('pinned_at')
                ->count();

            abort_if($pinCount >= Message::MAX_PINS, 422, 'This conversation has reached its pin limit.');

            $message->forceFill([
                'pinned_at' => now(),
                'pinned_by_id' => $user->id,
            ])->save();

            return ChatMessageFormatter::format(
                $message->fresh(ChatMessageFormatter::relations()),
                $user->id,
            );
        });

        $this->broadcasts->dispatch(
            new MessagePinned((int) $message->conversation_id, $payload, true),
            toOthers: true,
        );

        return response()->json(['data' => $payload]);
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        $user = $request->user();

        $this->assertParticipant($message, $user);

        if ($message->pinned_at !== null || $message->pinned_by_id !== null) {
            $message->forceFill([
                'pinned_at' => null,
                'pinned_by_id' => null,
            ])->save();
        }

        $payload = ChatMessageFormatter::format(
            $message->fresh(ChatMessageFormatter::relations()),
            $user->id,
        );

        $this->broadcasts->dispatch(
            new MessagePinned((int) $message->conversation_id, $payload, false),
            toOthers: true,
        );

        return response()->json(['data' => $payload]);
    }

    private function assertParticipant(Message $message, User $user): void
    {
        abort_unless($message->conversation->hasAccessFor($user), 403);
    }
}
