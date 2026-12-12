<?php

namespace App\Http\Controllers\Chat;

use App\Events\Chat\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationInvite;
use App\Models\User;
use App\Services\Broadcasting\BroadcastGateway;
use App\Services\Chat\ChatMessageFormatter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function __construct(private BroadcastGateway $broadcasts) {}

    public function users(Request $request): JsonResponse
    {
        $currentUser = $request->user();
        $keyword = trim((string) $request->query('q', ''));
        $onlineCutoff = now()->subMinutes(2)->timestamp;

        $activeSessionsSubquery = DB::table('sessions')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(last_activity) as last_activity');

        $recentDmSubquery = DB::table('conversations as c')
            ->join('conversation_user as me', function ($join) use ($currentUser) {
                $join->on('me.conversation_id', '=', 'c.id')
                    ->where('me.user_id', '=', $currentUser->id);
            })
            ->join('conversation_user as other', function ($join) use ($currentUser) {
                $join->on('other.conversation_id', '=', 'c.id')
                    ->where('other.user_id', '!=', $currentUser->id);
            })
            ->where('c.is_group', false)
            ->groupBy('other.user_id')
            ->selectRaw('other.user_id as other_user_id, MAX(c.last_message_at) as last_messaged_at');

        $usersQuery = User::query()
            ->where('users.id', '!=', $currentUser->id)
            ->leftJoinSub($recentDmSubquery, 'recent_dm', function ($join) {
                $join->on('users.id', '=', 'recent_dm.other_user_id');
            })
            ->leftJoinSub($this->interactionSubquery('likes', 'user_id', 'bleep_id', $currentUser->id), 'interaction_likes_given', function ($join) {
                $join->on('users.id', '=', 'interaction_likes_given.user_id');
            })
            ->leftJoinSub($this->interactionSubquery('likes', 'user_id', 'bleep_id', $currentUser->id, reverse: true), 'interaction_likes_received', function ($join) {
                $join->on('users.id', '=', 'interaction_likes_received.user_id');
            })
            ->leftJoinSub($this->interactionSubquery('comments', 'user_id', 'bleep_id', $currentUser->id), 'interaction_comments_given', function ($join) {
                $join->on('users.id', '=', 'interaction_comments_given.user_id');
            })
            ->leftJoinSub($this->interactionSubquery('comments', 'user_id', 'bleep_id', $currentUser->id, reverse: true), 'interaction_comments_received', function ($join) {
                $join->on('users.id', '=', 'interaction_comments_received.user_id');
            })
            ->leftJoin('followings as i_follow_them', function ($join) use ($currentUser) {
                $join->on('i_follow_them.followed_id', '=', 'users.id')
                    ->where('i_follow_them.follower_id', '=', $currentUser->id);
            })
            ->leftJoin('followings as they_follow_me', function ($join) use ($currentUser) {
                $join->on('they_follow_me.follower_id', '=', 'users.id')
                    ->where('they_follow_me.followed_id', '=', $currentUser->id);
            })
            ->leftJoin('blocked_users as blocked_by_me', function ($join) use ($currentUser) {
                $join->on('blocked_by_me.blocked_id', '=', 'users.id')
                    ->where('blocked_by_me.blocker_id', '=', $currentUser->id);
            })
            ->leftJoin('blocked_users as blocked_me', function ($join) use ($currentUser) {
                $join->on('blocked_me.blocker_id', '=', 'users.id')
                    ->where('blocked_me.blocked_id', '=', $currentUser->id);
            })
            ->leftJoinSub($activeSessionsSubquery, 'active_sessions', function ($join) {
                $join->on('users.id', '=', 'active_sessions.user_id');
            })
            ->select([
                'users.id',
                'users.username',
                'users.dname',
                'users.profile_picture',
                'users.last_active_at',
                'recent_dm.last_messaged_at',
                'active_sessions.last_activity',
            ])
            ->selectRaw('CASE WHEN i_follow_them.id IS NOT NULL AND they_follow_me.id IS NOT NULL THEN 1 ELSE 0 END as is_friend')
            ->selectRaw('COALESCE(interaction_likes_given.total, 0) + COALESCE(interaction_likes_received.total, 0) + COALESCE(interaction_comments_given.total, 0) + COALESCE(interaction_comments_received.total, 0) as interaction_score')
            ->whereNull('blocked_by_me.id')
            ->whereNull('blocked_me.id')
            ->whereNotNull('i_follow_them.id')
            ->whereNotNull('they_follow_me.id');

        if ($keyword !== '') {
            $usersQuery->where(function ($query) use ($keyword) {
                $query->where('users.username', 'like', '%'.$keyword.'%')
                    ->orWhere('users.dname', 'like', '%'.$keyword.'%');
            });
        }

        $users = $usersQuery
            ->orderByRaw('CASE WHEN recent_dm.last_messaged_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('recent_dm.last_messaged_at')
            ->orderByDesc('interaction_score')
            ->orderBy('users.username')
            ->get();

        $data = $users->map(function (User $user) use ($onlineCutoff) {
            $lastActivity = (int) ($user->last_activity ?? 0);
            $storedActivity = $user->last_active_at?->timestamp ?? 0;
            $lastSeen = max($lastActivity, $storedActivity);

            return [
                'id' => $user->id,
                'username' => $user->username,
                'dname' => $user->dname,
                'profile_picture_url' => $user->profile_picture_url,
                'is_friend' => (bool) $user->is_friend,
                'relation_label' => (bool) $user->is_friend ? 'Friend' : 'Stranger',
                'interaction_score' => (int) ($user->interaction_score ?? 0),
                'last_messaged_at' => $user->last_messaged_at ? Carbon::parse($user->last_messaged_at)->toIso8601String() : null,
                'is_online' => $lastActivity > 0 && $lastActivity >= $onlineCutoff,
                'last_seen_at' => $lastSeen > 0 ? Carbon::createFromTimestamp($lastSeen)->toIso8601String() : null,
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    /**
     * Count likes or comments between the current user and each other user.
     * With $reverse the interaction is incoming, otherwise it is outgoing.
     */
    private function interactionSubquery(
        string $table,
        string $actorColumn,
        string $bleepColumn,
        int $currentUserId,
        bool $reverse = false,
    ): Builder {
        $query = DB::table($table)
            ->join('bleeps', 'bleeps.id', '=', $table.'.'.$bleepColumn)
            ->whereNull('bleeps.deleted_at');

        if ($reverse) {
            $query->where('bleeps.user_id', $currentUserId)
                ->groupBy($table.'.'.$actorColumn)
                ->selectRaw($table.'.'.$actorColumn.' as user_id, COUNT(*) as total');
        } else {
            $query->where($table.'.'.$actorColumn, $currentUserId)
                ->groupBy('bleeps.user_id')
                ->selectRaw('bleeps.user_id as user_id, COUNT(*) as total');
        }

        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $conversations = $user->conversations()
            ->with([
                'participants:id,username,dname,profile_picture',
                'sharedThemeSetter:id,username,dname',
                'latestMessage' => fn ($query) => $query->with(ChatMessageFormatter::relations()),
                'invites' => fn ($query) => $query->where('status', ConversationInvite::STATUS_PENDING)->with('user'),
            ])
            ->orderByDesc('conversation_user.is_pinned')
            ->orderByDesc('last_message_at')
            ->get()
            // A direct thread is strictly the two people it belongs to. Stray
            // pivot rows must not put it back in someone's sidebar.
            ->filter(fn (Conversation $conversation) => $conversation->is_group || $conversation->hasAccessFor($user))
            ->values();

        $participantIds = $conversations
            ->flatMap(fn (Conversation $conversation) => $conversation->participants->pluck('id'))
            ->unique()
            ->values();

        $onlineCutoff = now()->subMinutes(2)->timestamp;
        $lastActivityByUserId = DB::table('sessions')
            ->whereIn('user_id', $participantIds)
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(last_activity) as last_activity')
            ->pluck('last_activity', 'user_id');

        // Sessions disappear on logout and expiry, so keep the persistent
        // last-seen stamp as the fallback for members who have been away.
        $lastSeenByUserId = User::query()
            ->whereIn('id', $participantIds)
            ->whereNotNull('last_active_at')
            ->pluck('last_active_at', 'id')
            ->map(fn ($lastActiveAt) => Carbon::parse($lastActiveAt)->timestamp);

        $conversationIds = $conversations->pluck('id');
        $unreadCounts = DB::table('messages as m')
            ->join('conversation_user as cu', function ($join) use ($user) {
                $join->on('cu.conversation_id', '=', 'm.conversation_id')
                    ->where('cu.user_id', '=', $user->id);
            })
            ->whereIn('m.conversation_id', $conversationIds)
            ->where('m.sender_id', '!=', $user->id)
            ->whereRaw('(cu.last_read_at IS NULL OR m.created_at > cu.last_read_at)')
            ->whereNull('m.deleted_at')
            ->groupBy('m.conversation_id')
            ->selectRaw('m.conversation_id, COUNT(*) as unread_count')
            ->pluck('unread_count', 'conversation_id');

        $data = $conversations->map(function (Conversation $conversation) use ($user, $unreadCounts) {
            $participants = $conversation->participants->map(fn ($participant) => [
                'id' => $participant->id,
                'username' => $participant->username,
                'dname' => $participant->dname,
                'profile_picture_url' => $participant->profile_picture_url,
                'role' => $participant->pivot?->role,
                'left_at' => $participant->pivot?->left_at
                    ? Carbon::parse($participant->pivot->left_at)->toIso8601String()
                    : null,
                'last_read_at' => optional($participant->pivot?->last_read_at)?->toIso8601String(),
                'is_online' => false,
                'last_seen_at' => null,
            ])->values();

            $otherNames = $conversation->participants
                ->where('id', '!=', $user->id)
                ->map(fn ($participant) => $participant->dname ?: $participant->username)
                ->values();

            $otherParticipants = $conversation->participants
                ->where('id', '!=', $user->id)
                ->values();

            $lastMessage = $conversation->latestMessage;
            $viewerPivot = $conversation->pivot;
            $isAdmin = $viewerPivot && $viewerPivot->left_at === null && $viewerPivot->role === 'admin';

            return [
                'id' => $conversation->id,
                'name' => $conversation->name,
                'title' => $conversation->is_group
                    ? ($conversation->name ?: 'Group Chat')
                    : ($otherNames->first() ?: 'Direct Message'),
                'is_group' => $conversation->is_group,
                'avatar' => $otherParticipants->first()?->profile_picture_url,
                'avatar_url' => $conversation->avatar_path
                    ? asset('storage/'.ltrim($conversation->avatar_path, '/'))
                    : ($conversation->is_group ? null : $otherParticipants->first()?->profile_picture_url),
                'shared_theme' => $conversation->shared_theme,
                'shared_theme_set_by' => $conversation->sharedThemeSetter?->only(['id', 'username', 'dname']),
                'shared_theme_set_at' => optional($conversation->shared_theme_set_at)?->toIso8601String(),
                'theme_opt_out' => (bool) ($viewerPivot?->theme_opt_out ?? false),
                'participants' => $participants,
                'role' => $viewerPivot?->role,
                'is_admin' => (bool) $isAdmin,
                'invite_only' => (bool) $conversation->invite_only,
                'invite_token' => $isAdmin ? $conversation->invite_token : null,
                'invite_url' => $isAdmin && $conversation->invite_token
                    ? route('chat.join', $conversation->invite_token)
                    : null,
                'pending_invites' => $isAdmin
                    ? $conversation->invites->map(fn (ConversationInvite $invite) => [
                        'id' => $invite->id,
                        'user_id' => $invite->user_id,
                        'username' => $invite->user?->username,
                        'dname' => $invite->user?->dname,
                        'profile_picture_url' => $invite->user?->profile_picture_url,
                        'requested_at' => optional($invite->created_at)->toIso8601String(),
                    ])->values()
                    : [],
                'last_read_at' => optional($conversation->pivot->last_read_at)?->toIso8601String(),
                'left_at' => $conversation->pivot->left_at
                    ? Carbon::parse($conversation->pivot->left_at)->toIso8601String()
                    : null,
                'has_left' => $conversation->pivot->left_at !== null,
                'last_message_at' => optional($conversation->last_message_at)?->toIso8601String(),
                'last_message' => $lastMessage ? ChatMessageFormatter::format($lastMessage, $user->id) : null,
                'unread_count' => (int) ($unreadCounts[$conversation->id] ?? 0),
            ];
        })->map(function (array $conversation) use ($lastActivityByUserId, $lastSeenByUserId, $onlineCutoff) {
            $conversation['participants'] = collect($conversation['participants'])
                ->map(function (array $participant) use ($lastActivityByUserId, $lastSeenByUserId, $onlineCutoff) {
                    $lastActivity = (int) ($lastActivityByUserId[$participant['id']] ?? 0);
                    $lastSeen = max($lastActivity, (int) ($lastSeenByUserId[$participant['id']] ?? 0));

                    $participant['is_online'] = $lastActivity > 0 && $lastActivity >= $onlineCutoff;
                    $participant['last_seen_at'] = $lastSeen > 0
                        ? Carbon::createFromTimestamp($lastSeen)->toIso8601String()
                        : null;

                    return $participant;
                })
                ->values()
                ->all();

            return $conversation;
        })->values();

        return response()->json(['data' => $data]);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless($conversation->canReadHistoryFor($user), 403);

        $limit = max(1, min(100, (int) $request->query('limit', 20)));
        $beforeId = (int) $request->query('before_id', 0);

        $query = $conversation->messages()
            ->withTrashed()
            ->with(ChatMessageFormatter::relations())
            ->orderByDesc('id');

        if ($beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $rawMessages = $query
            ->limit($limit + 1)
            ->get();

        $hasMore = $rawMessages->count() > $limit;

        $messages = $rawMessages
            ->take($limit)
            ->reverse()
            ->values();

        $nextBeforeId = optional($messages->first())->id;

        return response()->json([
            'data' => $messages->map(fn ($message) => ChatMessageFormatter::format($message, $user->id))->values(),
            'meta' => [
                'limit' => $limit,
                'has_more' => $hasMore,
                'next_before_id' => $nextBeforeId,
            ],
        ]);
    }

    public function createDirect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        if ((int) $validated['user_id'] === (int) $request->user()->id) {
            return response()->json([
                'message' => 'Cannot create a direct conversation with yourself.',
            ], 422);
        }

        $me = $request->user();
        $otherUserId = (int) $validated['user_id'];
        $otherUser = User::findOrFail($otherUserId);

        if ($me->isBlockedOrHasBlocked($otherUser)) {
            return response()->json([
                'message' => 'Messaging is unavailable due to a block relationship.',
            ], 403);
        }

        $existing = Conversation::query()
            ->where('is_group', false)
            ->whereHas('participants', fn ($query) => $query->where('users.id', $me->id))
            ->whereHas('participants', fn ($query) => $query->where('users.id', $otherUserId))
            ->get()
            ->first(function (Conversation $conversation) use ($me, $otherUserId) {
                $activeIds = $conversation->activeParticipantIds();

                return count($activeIds) === 2
                    && in_array((int) $me->id, $activeIds, true)
                    && in_array($otherUserId, $activeIds, true);
            });

        if (! $existing) {
            if (! $otherUser->canReceiveDirectMessageFrom($me)) {
                return response()->json([
                    'message' => 'This user is not accepting direct messages from you.',
                ], 403);
            }

            $existing = Conversation::create([
                'name' => null,
                'is_group' => false,
                'creator_id' => $me->id,
            ]);

            $existing->participants()->attach([
                $me->id => [
                    'role' => 'member',
                    'joined_at' => now(),
                ],
                $otherUserId => [
                    'role' => 'member',
                    'joined_at' => now(),
                ],
            ]);
        }

        $this->broadcasts->dispatch(new ConversationUpdated($otherUserId, $existing->id));

        return response()->json([
            'data' => [
                'id' => $existing->id,
            ],
        ]);
    }

    public function leave(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $participant = $conversation->activeParticipants()
            ->where('users.id', $user->id)
            ->first();

        abort_unless($participant, 403);

        if (! $conversation->is_group) {
            return response()->json([
                'message' => 'Only group chats can be left.',
            ], 422);
        }

        if ($participant->pivot->left_at !== null) {
            return response()->json(['data' => ['has_left' => true]]);
        }

        $conversation->messages()->create([
            'sender_id' => $user->id,
            'body' => sprintf(
                '%s left this group chat%s',
                $user->dname ?: $user->username,
                $conversation->name ? " ({$conversation->name})" : ''
            ),
        ]);

        $conversation->participants()->updateExistingPivot($user->id, [
            'left_at' => now(),
        ]);

        $conversation->update(['last_message_at' => now()]);

        $remainingParticipantIds = $conversation->participants()
            ->wherePivotNull('left_at')
            ->pluck('users.id');

        foreach ($remainingParticipantIds as $participantId) {
            $this->broadcasts->dispatch(new ConversationUpdated((int) $participantId, $conversation->id));
        }

        return response()->json(['data' => ['has_left' => true]]);
    }

    public function createGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'user_ids' => ['required', 'array', 'min:2', 'max:50'],
            'user_ids.*' => ['required', 'integer', 'exists:users,id'],
        ]);

        $me = $request->user();
        $userIds = collect($validated['user_ids'])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id !== (int) $me->id)
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            return response()->json(['message' => 'At least one other user is required.'], 422);
        }

        $conversation = Conversation::create([
            'name' => trim($validated['name']),
            'is_group' => true,
            'creator_id' => $me->id,
        ]);

        $attach = $userIds
            ->push((int) $me->id)
            ->mapWithKeys(fn ($id) => [
                $id => [
                    'role' => $id === (int) $me->id ? 'admin' : 'member',
                    'joined_at' => now(),
                ],
            ])
            ->all();

        $conversation->participants()->attach($attach);

        foreach ($userIds as $userId) {
            $this->broadcasts->dispatch(new ConversationUpdated($userId, $conversation->id));
        }

        return response()->json(['data' => ['id' => $conversation->id]]);
    }
}
