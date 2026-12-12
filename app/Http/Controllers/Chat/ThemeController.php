<?php

namespace App\Http\Controllers\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\ApplySharedThemeRequest;
use App\Http\Requests\Chat\StorePersonalThemeRequest;
use App\Http\Requests\Chat\ToggleThemeOptOutRequest;
use App\Http\Requests\Chat\UploadThemeBackgroundRequest;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Broadcasting\BroadcastGateway;
use App\Services\Chat\ChatSystemMessenger;
use App\Services\Chat\ChatThemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ThemeController extends Controller
{
    public function __construct(private BroadcastGateway $broadcasts) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->getPreferences()->chat_theme ?: ChatThemeService::defaults(),
        ]);
    }

    public function store(StorePersonalThemeRequest $request): JsonResponse
    {
        $user = $request->user();
        $theme = ChatThemeService::normalize($request->validated('theme'));

        $user->getPreferences()->update(['chat_theme' => $theme]);

        $notice = null;
        $conversationId = $request->validated('conversation_id');

        if ($conversationId) {
            $conversation = Conversation::findOrFail($conversationId);
            $this->requireParticipant($request, $conversation);

            $notice = app(ChatSystemMessenger::class)->post(
                $conversation,
                $user,
                'theme.personal',
                $this->nameOf($user).' changed their chat theme',
            );
        }

        return response()->json(['data' => $theme, 'message' => $notice]);
    }

    public function applyShared(ApplySharedThemeRequest $request, Conversation $conversation): JsonResponse
    {
        $this->requireGroupAdmin($request, $conversation);

        $theme = ChatThemeService::normalize($request->validated('theme'));

        $conversation->update([
            'shared_theme' => $theme,
            'shared_theme_set_by' => $request->user()->id,
            'shared_theme_set_at' => now(),
        ]);

        // The admin explicitly chose a new design, so every member starts from
        // it again even if they had opted out of an older one.
        $conversation->participants()->updateExistingPivot(
            $conversation->activeParticipants()->pluck('users.id')->all(),
            ['theme_opt_out' => false],
        );

        $notice = app(ChatSystemMessenger::class)->post(
            $conversation,
            $request->user(),
            'theme.shared',
            $this->nameOf($request->user()).' applied a new chat theme',
        );

        return response()->json(['data' => $theme, 'message' => $notice]);
    }

    public function optOut(ToggleThemeOptOutRequest $request, Conversation $conversation): JsonResponse
    {
        $this->requireParticipant($request, $conversation);

        $optOut = (bool) $request->validated('opt_out');

        $conversation->participants()->updateExistingPivot($request->user()->id, [
            'theme_opt_out' => $optOut,
        ]);

        $this->broadcasts->dispatch(new ConversationUpdated($request->user()->id, $conversation->id));

        return response()->json(['data' => ['theme_opt_out' => $optOut]]);
    }

    public function uploadBackground(UploadThemeBackgroundRequest $request): JsonResponse
    {
        $path = $request->file('image')->store(
            'theme-backgrounds/'.$request->user()->id,
            'public',
        );

        return response()->json([
            'path' => $path,
            'url' => asset('storage/'.ltrim($path, '/')),
        ], 201);
    }

    public function memberTheme(Request $request, Conversation $conversation, User $user): JsonResponse
    {
        $this->requireParticipant($request, $conversation);

        abort_unless($conversation->hasAccessFor($user), 404);

        return response()->json([
            'data' => $user->getPreferences()->chat_theme ?: ChatThemeService::defaults(),
        ]);
    }

    public function share(Request $request, Conversation $conversation): JsonResponse
    {
        $this->requireParticipant($request, $conversation);

        $theme = $request->user()->getPreferences()->chat_theme ?: ChatThemeService::defaults();

        $notice = app(ChatSystemMessenger::class)->post(
            $conversation,
            $request->user(),
            'theme.share',
            $this->nameOf($request->user()).' shared their chat theme',
            ['theme' => $theme],
        );

        return response()->json(['message' => $notice]);
    }

    private function requireParticipant(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->hasAccessFor($request->user()), 403);
    }

    private function requireGroupAdmin(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->is_group, 422, 'This is not a group chat.');

        $pivot = $conversation->participants()
            ->where('users.id', $request->user()->id)
            ->first()?->pivot;

        if (! $pivot || $pivot->left_at !== null || $pivot->role !== 'admin') {
            throw new HttpException(403, 'Only group admins can do that.');
        }
    }

    private function nameOf(?User $user): string
    {
        return $user?->dname ?: ($user?->username ?? 'Someone');
    }
}
