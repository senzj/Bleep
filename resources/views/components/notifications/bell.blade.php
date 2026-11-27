@auth
    @php
        $bellUnreadCount = once(fn () => app(\App\Services\Notifications\NotificationService::class)->unreadCount(Auth::user()));
        $bellSound = Auth::user()->preferences?->recieve_notification_sound
            ?? \App\Models\UserPreferences::defaults()['recieve_notification_sound'];
    @endphp

    {{-- Notifications live on their own page. The bell is a direct link with a
         live badge; there is no dropdown panel to distract from the page. --}}
    <a
        href="{{ route('notifications.index') }}"
        class="btn btn-ghost btn-circle"
        data-notifications-link
        data-user-id="{{ Auth::id() }}"
        data-unread-count="{{ $bellUnreadCount }}"
        data-count-url="{{ route('notifications.unread-count') }}"
        data-sound-url="{{ $bellSound }}"
        aria-label="Notifications{{ $bellUnreadCount > 0 ? ', '.$bellUnreadCount.' unread' : '' }}"
        {{ $attributes }}
    >
        <span class="relative inline-flex">
            <i data-lucide="bell" class="w-5 h-5"></i>
            <span
                class="nav-notification-unread-badge absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-error px-1 text-[10px] font-bold leading-none text-white{{ $bellUnreadCount > 0 ? '' : ' hidden' }}"
            >{{ $bellUnreadCount > 0 ? ($bellUnreadCount > 99 ? '99+' : $bellUnreadCount) : '' }}</span>
        </span>
    </a>
@endauth
