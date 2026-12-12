<?php

namespace App\Http\Controllers\Bleep;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Models\Comments;
use App\Models\User;
use App\Services\ContentWindowService;
use App\Services\MediaUploadService;
use App\Services\Mentions\MentionService;
use App\Services\Notifications\NotificationData;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CommentsRepliesController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Display a listing of the resource with pagination.
     */
    public function index(Request $request, Comments $comment)
    {
        $comment->loadMissing('bleep.user.preferences');

        abort_unless($comment->bleep?->isVisibleTo(Auth::user()), 404);

        $perPage = 5;
        $page = max(1, (int) $request->integer('page', 1));
        $depth = max(1, (int) $request->integer('depth', $comment->depth() + 1));

        $viewerSeed = Auth::check() ? Auth::id() : $request->session()->getId();

        $repliesQuery = $comment->replies()
            ->with(['user', 'bleep'])
            ->withCount(['likes', 'replies']);

        $preferences = Auth::user()?->getPreferences();

        if ($preferences && $preferences->show_anonymous_comments === false) {
            $repliesQuery->where('is_anonymous', false);
        }

        if (Auth::check()) {
            $repliesQuery->withExists([
                'likes as liked' => fn ($query) => $query->where('user_id', Auth::id()),
            ]);
        }

        $replies = $repliesQuery->paginate($perPage, ['*'], 'page', $page);

        // Transform replies to JSON format
        $transformedReplies = $replies->map(fn ($reply) => $this->transformComment($reply, $viewerSeed))->values();

        return response()->json([
            'replies' => $transformedReplies,
            'has_more' => $replies->hasMorePages(),
            'next_page' => $replies->currentPage() + 1,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, Comments $comment)
    {
        $comment->loadMissing('bleep.user.preferences');

        abort_unless($comment->bleep?->isVisibleTo(Auth::user()), 404);

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
            'is_anonymous' => ['boolean'],
            'is_nsfw' => ['boolean'],
            'media' => [
                'nullable',
                'file',
                config('media.mimes_rule'),
                'max:50480',
            ],
        ]);

        if (! $request->filled('message') && ! $request->hasFile('media')) {
            return response()->json([
                'message' => 'Write something or attach media.',
            ], 422);
        }

        $reply = Comments::create([
            'user_id' => Auth::id(),
            'bleep_id' => $comment->bleep_id,
            'parent_id' => $comment->id,
            'message' => $data['message'],
            'is_anonymous' => $request->boolean('is_anonymous'),
            'is_nsfw' => $request->boolean('is_nsfw'),
        ]);

        if ($request->hasFile('media')) {
            try {
                $mediaMeta = MediaUploadService::saveCommentMedia(
                    $request->file('media'),
                    $reply->id
                );

                $reply->update([
                    'media_path' => $mediaMeta['path'],
                    'media_type' => $mediaMeta['type'],
                    'media_mime' => $mediaMeta['mime'],
                ]);
            } catch (\Exception $e) {
                $reply->delete();

                return response()->json([
                    'message' => 'Failed to upload media: '.$e->getMessage(),
                ], 422);
            }
        }

        $reply->load(['user', 'bleep']);
        $reply->loadCount(['likes', 'replies']);
        $reply->setAttribute('liked', false);

        $mentioned = MentionService::syncComment($reply);

        $this->notifyParentAuthor($comment, $reply);
        $this->notifyMentioned($reply, $mentioned, excluded: [$comment->user_id]);

        $viewerSeed = Auth::check() ? Auth::id() : $request->session()->getId();
        $transformed = $this->transformComment($reply, $viewerSeed);

        return response()->json($transformed);
    }

    /**
     * Notify the author of the comment being replied to.
     */
    private function notifyParentAuthor(Comments $parent, Comments $reply): void
    {
        $parent->loadMissing('user');

        if (! $parent->user) {
            return;
        }

        $this->notifications->notify($parent->user, NotificationType::CommentReplied, [
            'actor' => Auth::user(),
            'subject' => $reply,
            'url' => route('post', $parent->bleep_id).'?comment='.$reply->id,
            'group_key' => 'reply:comment:'.$parent->id,
            'data' => NotificationData::comment($reply),
        ]);
    }

    /**
     * Notify people named with @username in the reply body.
     *
     * @param  Collection<int, User>  $mentioned
     * @param  array<int, int|string|null>  $excluded
     */
    private function notifyMentioned(Comments $reply, $mentioned, array $excluded = []): void
    {
        $recipients = $mentioned->reject(fn ($user) => in_array((int) $user->id, array_map('intval', $excluded), true));

        foreach ($recipients as $recipient) {
            $this->notifications->notify($recipient, NotificationType::CommentMentioned, [
                'actor' => Auth::user(),
                'subject' => $reply,
                'url' => route('post', $reply->bleep_id).'?comment='.$reply->id,
                'group_key' => 'comment:mention:'.$reply->id.':'.$recipient->id,
                'data' => NotificationData::comment($reply),
            ]);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show()
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit()
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update()
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy()
    {
        //
    }

    /**
     * Transform a comment to API response format
     */
    protected function transformComment(Comments $comment, $viewerSeed = null): array
    {
        $user = $comment->user;
        $viewerSeed = $viewerSeed ?? (Auth::check() ? Auth::id() : request()->session()->getId());
        $bleep = $comment->bleep;

        $displayName = $comment->is_anonymous
            ? ($bleep ? $bleep->anonymousDisplayNameFor($viewerSeed) : 'Anonymous')
            : (optional($user)->dname ?? 'Unknown');

        $likesCount = $comment->getAttribute('likes_count');
        $repliesCount = $comment->getAttribute('replies_count');
        $liked = $comment->getAttribute('liked');

        return [
            'id' => $comment->id,
            'parent_id' => $comment->parent_id,
            'message' => $comment->message,
            'created_at' => optional($comment->created_at)->toDateTimeString(),
            'created_at_iso' => optional($comment->created_at)->toIso8601String(),
            'diffTimestamp' => optional($comment->created_at)->diffForHumans(),
            'is_anonymous' => (bool) $comment->is_anonymous,
            'is_nsfw' => (bool) $comment->is_nsfw,
            'display_name' => $displayName,
            'canEdit' => Auth::check() && Auth::id() === $comment->user_id
                && ContentWindowService::canEdit($comment->created_at),
            'canDelete' => Auth::check() && Auth::id() === $comment->user_id
                && ContentWindowService::canDelete($comment->created_at),
            'media' => $comment->media_path,
            'likes_count' => $likesCount !== null ? (int) $likesCount : $comment->likes()->count(),
            'liked' => $liked !== null ? (bool) $liked : (Auth::check() && $comment->likes()->where('user_id', Auth::id())->exists()),
            'replies_count' => $repliesCount !== null ? (int) $repliesCount : $comment->replies()->count(),
            'isOP' => Auth::check() && $bleep && $comment->user_id === $bleep->user_id,
            'user' => [
                'id' => $comment->is_anonymous ? null : optional($user)->id,
                'username' => $comment->is_anonymous ? null : optional($user)->username,
                'profile_picture' => $comment->is_anonymous ? null : optional($user)->profile_picture_url,
                'dname' => $comment->is_anonymous ? null : optional($user)->dname,
                'role' => $comment->is_anonymous ? null : optional($user)->role,
                'is_verified' => $comment->is_anonymous ? null : (bool) optional($user)->is_verified,
            ],
        ];
    }
}
