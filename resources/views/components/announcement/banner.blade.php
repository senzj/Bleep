@props(['flush' => false])

@php
    $announcement = \App\Services\System\SystemSettings::values();
    $announcementMessage = $announcement['announcement_message'] ?? null;
    $announcementEnabled = (bool) ($announcement['announcement_enabled'] ?? false);
    $announcementLevel = $announcement['announcement_level'] ?? 'warning';

    if (! in_array($announcementLevel, ['info', 'success', 'warning', 'error'], true)) {
        $announcementLevel = 'warning';
    }

    // Chat is a full-viewport surface: announcements and updates stay out of it.
    $onChatPage = request()->routeIs('messages', 'chat.conversation');
@endphp

@if (! $onChatPage && $announcementEnabled && filled($announcementMessage))
    @php
        $announcementKey = 'admin-'.md5($announcementMessage);
    @endphp

    {{-- Runs before the banner is parsed: if this exact message was dismissed,
         inject the hide rule now so the banner never paints and then vanish. --}}
    <script>
        (() => {
            const key = @js($announcementKey);
            const storageKey = `bleep.announcement.${key}`;
            const styleId = `announcement-dismissed-${key}`;

            let dismissed = false;

            try {
                dismissed = window.localStorage.getItem(storageKey) !== null;
            } catch {
                return;
            }

            if (!dismissed || document.getElementById(styleId)) return;

            const style = document.createElement('style');
            style.id = styleId;
            style.textContent = `[data-announcement-key="${key}"]{display:none!important}`;
            document.head.appendChild(style);
        })();
    </script>

    <div class="{{ $flush ? 'pt-2' : 'px-2 pt-2 sm:px-4 lg:px-6' }}" data-announcement-root>
        <div
            class="alert alert-{{ $announcementLevel }} relative {{ $flush ? '' : 'mx-auto' }} flex w-full {{ $flush ? '' : 'max-w-7xl' }} items-start gap-3 pr-10 text-left"
            role="status"
            data-announcement="admin"
            data-announcement-key="{{ $announcementKey }}"
        >
            <button
                type="button"
                class="btn btn-ghost btn-xs btn-circle absolute right-2 top-2"
                data-announcement-dismiss
                aria-label="Dismiss announcement"
            >
                <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
            </button>

            <i data-lucide="megaphone" class="h-5 w-5 shrink-0 stroke-current" aria-hidden="true"></i>

            <div class="min-w-0 whitespace-pre-line text-sm">{{ $announcementMessage }}</div>
        </div>
    </div>
@endif
