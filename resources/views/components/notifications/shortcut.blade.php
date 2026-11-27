@auth
    @php
        $shortcutUnread = once(fn () => app(\App\Services\Notifications\NotificationService::class)->unreadCount(Auth::user()));
    @endphp

    <a
        href="{{ route('notifications.index') }}"
        class="flex items-center justify-between gap-3 rounded-lg border border-base-200 bg-base-100 px-4 py-3 shadow-lg transition-colors hover:bg-base-200/60"
        data-notifications-link
        data-user-id="{{ Auth::id() }}"
        data-unread-count="{{ $shortcutUnread }}"
        data-count-url="{{ route('notifications.unread-count') }}"
        aria-label="Open notifications"
    >
        <span class="flex min-w-0 items-center gap-3">
            <span class="relative inline-flex" aria-hidden="true">
                <i data-lucide="bell" class="h-5 w-5"></i>
                <span
                    class="nav-notification-unread-badge absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-error px-1 text-[10px] font-bold leading-none text-white{{ $shortcutUnread > 0 ? '' : ' hidden' }}"
                >{{ $shortcutUnread > 0 ? ($shortcutUnread > 99 ? '99+' : $shortcutUnread) : '' }}</span>
            </span>

            <span class="min-w-0">
                <span class="block text-sm font-semibold">Notifications</span>
                <span class="block truncate text-xs text-base-content/60" data-notifications-unread-text>
                    {{ $shortcutUnread > 0 ? $shortcutUnread.' unread' : "You're all caught up" }}
                </span>
            </span>
        </span>

        <i data-lucide="chevron-right" class="h-4 w-4 shrink-0 text-base-content/40" aria-hidden="true"></i>
    </a>
@endauth
