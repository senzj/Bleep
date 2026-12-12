<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\PinnedMessagesRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatMessageFormatter;
use App\Services\Chat\MessageFilter;
use Illuminate\Http\JsonResponse;

class PinnedMessageController extends Controller
{
    public function index(PinnedMessagesRequest $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless($conversation->hasAccessFor($user), 403);

        $query = $conversation->messages()->getQuery()
            ->with(ChatMessageFormatter::relations())
            ->whereNull('deleted_at')
            ->whereNotNull('pinned_at');

        $messages = MessageFilter::apply($query, $request)
            ->orderByDesc('pinned_at')
            ->orderByDesc('id')
            ->limit(Message::MAX_PINS)
            ->get();

        return response()->json([
            'data' => $messages
                ->map(fn (Message $message) => ChatMessageFormatter::format($message, (int) $user->id))
                ->values(),
        ]);
    }
}
