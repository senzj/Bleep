@auth
    @php
        $configUnread = once(fn () => app(\App\Services\Notifications\NotificationService::class)->unreadCount(Auth::user()));
        $configSound = Auth::user()->preferences?->recieve_notification_sound
            ?? \App\Models\UserPreferences::defaults()['recieve_notification_sound'];
    @endphp

    {{-- One config node per page so the live badge and sound work on every
         layout, including phones where the bell lives inside the menu drawer. --}}
    <div
        hidden
        data-notifications-config
        data-user-id="{{ Auth::id() }}"
        data-unread-count="{{ $configUnread }}"
        data-count-url="{{ route('notifications.unread-count') }}"
        data-sound-url="{{ $configSound }}"
    ></div>
@endauth
