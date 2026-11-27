{{-- Vertical Sidebar Navigation --}}
{{-- Desktop: Static sidebar in document flow --}}
<aside id="vertical-nav-desktop" class="hidden lg:flex flex-col w-58 h-screen sticky top-0 bg-base-200/95 shadow-lg shrink-0">
    {{-- Logo --}}
    <div class="flex items-center justify-between gap-2 border-b border-base-200 p-4">
        <a href="{{ route('home') }}" class="flex items-center gap-2 text-xl font-bold rounded-lg" aria-current="{{ request()->routeIs('home') ? 'page' : 'false' }}">
            <img src="{{ asset('Bleep_Icon.png') }}" alt="Bleep Logo" class="w-8 h-8">
            <span class="sidebar-text">Bleep</span>
        </a>

        {{-- <x-notifications.bell /> --}}
    </div>

    {{-- Navigations --}}
    <nav class="flex flex-col p-2 space-y-1 flex-1 overflow-y-auto">
        {{-- Navigation links --}}
        <x-include.navlinks />

        {{-- Notifications --}}
        @php
            $sidebarUnreadCount = once(fn () => app(\App\Services\Notifications\NotificationService::class)->unreadCount(Auth::user()));
            $sidebarSound = Auth::user()->preferences?->recieve_notification_sound
                ?? \App\Models\UserPreferences::defaults()['recieve_notification_sound'];
        @endphp
        <a
            href="{{ route('notifications.index') }}"
            class="nav-link flex items-center gap-3 px-3 py-2 rounded-sm {{ request()->routeIs('notifications.*') ? 'bg-primary text-primary-content' : '' }}"
            data-notifications-link
            data-user-id="{{ Auth::id() }}"
            data-unread-count="{{ $sidebarUnreadCount }}"
            data-count-url="{{ route('notifications.unread-count') }}"
            data-sound-url="{{ $sidebarSound }}"
            aria-current="{{ request()->routeIs('notifications.*') ? 'page' : 'false' }}"
        >
            <span class="relative shrink-0">
                <i data-lucide="bell" class="h-5 w-5"></i>
                <span
                    class="nav-notification-unread-badge absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-error px-1 text-[10px] font-bold text-white leading-none{{ $sidebarUnreadCount > 0 ? '' : ' hidden' }}"
                >{{ $sidebarUnreadCount > 0 ? ($sidebarUnreadCount > 99 ? '99+' : $sidebarUnreadCount) : '' }}</span>
            </span>
            <span class="sidebar-text">Notifications</span>
        </a>
    </nav>

    {{-- User profile --}}
    <div class="p-2">
        <x-include.userprofile />
    </div>

</aside>

{{-- Phones/tablets get the single bottom-right menu button from the mobile
     nav component; notifications are a page link inside that menu. --}}

<x-include.mobilenav />
