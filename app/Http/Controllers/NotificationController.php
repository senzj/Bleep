<?php

namespace App\Http\Controllers;

use App\Enums\NotificationAudience;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\NotificationPresenter;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Inbox page. Rows are fetched from the JSON inbox endpoint so expanding a
     * row never requires a full page reload.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $isStaff = $user->hasAdminAccess();

        return view('notifications.index', [
            'filter' => $this->normaliseFilter((string) $request->query('filter', 'all'), $isStaff),
            'isStaff' => $isStaff,
            'unreadCount' => $this->notifications->unreadCount($user),
        ]);
    }

    /**
     * Paginated inbox payload for the notifications page.
     */
    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        $filter = $this->normaliseFilter(
            (string) $request->query('filter', 'all'),
            $user->hasAdminAccess()
        );
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 50);

        $paginator = $this->inboxQuery($user, $filter)
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'notifications' => $this->present($paginator),
            'filter' => $filter,
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
            'next_page' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
            'unread_count' => $this->notifications->unreadCount($user),
        ]);
    }

    /**
     * Latest notifications for lightweight surfaces (badge/realtime clients).
     */
    public function data(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->integer('limit', 8), 1), 30);

        $items = $this->inboxQuery($request->user(), 'all')
            ->limit($limit)
            ->get();

        return response()->json([
            'notifications' => $items
                ->map(fn (Notification $notification) => NotificationPresenter::toArray($notification))
                ->values(),
            'unread_count' => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        abort_unless(
            (int) $notification->user_id === (int) $request->user()->id,
            404
        );

        $notification->markRead();

        return response()->json([
            'ok' => true,
            'unread_count' => $this->notifications->unreadCount($request->user()),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $this->notifications->markAllRead($request->user());

        return response()->json([
            'ok' => true,
            'updated' => $updated,
            'unread_count' => 0,
        ]);
    }

    private function normaliseFilter(string $filter, bool $isStaff): string
    {
        $allowed = $isStaff ? ['all', 'unread', 'staff'] : ['all', 'unread'];

        return in_array($filter, $allowed, true) ? $filter : 'all';
    }

    /**
     * @return HasMany<Notification, User>
     */
    private function inboxQuery(User $user, string $filter): HasMany
    {
        return $user->notifications()
            ->with('actor:id,username,dname,profile_picture')
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($filter === 'staff', fn ($query) => $query->whereIn('audience', [
                NotificationAudience::Moderator->value,
                NotificationAudience::Admin->value,
            ]))
            ->orderByDesc('updated_at')
            ->orderByDesc('id');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function present(LengthAwarePaginator $paginator): array
    {
        return collect($paginator->items())
            ->map(fn (Notification $notification) => NotificationPresenter::toArray($notification))
            ->values()
            ->all();
    }
}
