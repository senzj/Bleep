<x-layout>
    <x-slot:title>Notifications</x-slot:title>

    <div
        id="notifications-page"
        class="container mx-auto max-w-3xl px-4"
        data-inbox-url="{{ route('notifications.inbox') }}"
        data-filter="{{ $filter }}"
        data-read-url-template="{{ route('notifications.read', ['notification' => '__ID__']) }}"
        data-read-all-url="{{ route('notifications.read-all') }}"
    >
        <div class="overflow-hidden rounded-lg border border-base-300 bg-base-100 shadow-lg">
            {{-- Header --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-base-200 px-5 py-5 sm:px-6">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10">
                        <i data-lucide="bell" class="h-5 w-5 text-primary"></i>
                    </span>
                    <div>
                        <h1 class="text-2xl font-bold">Notifications</h1>
                        <p class="text-sm text-base-content/60" data-notifications-unread-text>
                            @if ($unreadCount > 0)
                                {{ $unreadCount }} unread
                            @else
                                You're all caught up
                            @endif
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    class="btn btn-outline btn-sm {{ $unreadCount > 0 ? '' : 'hidden' }}"
                    data-notification-mark-all
                    @disabled($unreadCount === 0)
                >
                    <i data-lucide="check-check" class="h-4 w-4"></i>
                    Mark all read
                </button>
            </div>

            {{-- Filters --}}
            <div class="flex flex-wrap items-center gap-2 border-b border-base-200 px-5 py-3 sm:px-6">
                @php
                    $filters = ['all' => 'All', 'unread' => 'Unread'];
                    if ($isStaff) {
                        $filters['staff'] = 'Staff';
                    }
                @endphp

                @foreach ($filters as $key => $label)
                    <a
                        href="{{ route('notifications.index', array_filter(['filter' => $key])) }}"
                        class="btn btn-sm {{ $filter === $key ? 'btn-primary' : 'btn-ghost' }}"
                        @if ($filter === $key) aria-current="page" @endif
                    >
                        {{ $label }}
                    </a>
                @endforeach

                <span class="ms-auto hidden text-xs text-base-content/50 sm:inline">
                    Expand a notification for the full details.
                </span>
            </div>

            {{-- Rows are injected by resources/js/notifications/page.js --}}
            <div data-notification-list aria-live="polite"></div>

            {{-- Loading skeleton --}}
            <div data-notification-loading class="divide-y divide-base-200/70">
                @foreach (range(1, 4) as $row)
                    <div class="flex items-start gap-3 px-5 py-4 sm:px-6">
                        <div class="h-10 w-10 shrink-0 animate-pulse rounded-full bg-base-300"></div>
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="h-3.5 w-2/3 animate-pulse rounded bg-base-300"></div>
                            <div class="h-3 w-1/3 animate-pulse rounded bg-base-300"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Empty --}}
            <div data-notification-empty hidden class="px-6 py-16 text-center">
                <i data-lucide="bell-off" class="mx-auto mb-4 h-12 w-12 text-base-content/30"></i>
                <p class="font-medium text-base-content/70">
                    @if ($filter === 'unread')
                        No unread notifications.
                    @elseif ($filter === 'staff')
                        No staff notifications yet.
                    @else
                        Nothing here yet.
                    @endif
                </p>
                <p class="mt-1 text-sm text-base-content/50">
                    Likes, comments, follows, shares and moderation updates will show up here.
                </p>
            </div>

            {{-- Error --}}
            <div data-notification-error hidden class="px-6 py-12 text-center">
                <i data-lucide="circle-alert" class="mx-auto mb-3 h-9 w-9 text-error"></i>
                <p class="text-sm font-medium">Notifications could not be loaded.</p>
                <p class="mt-1 text-sm text-base-content/50">Check your connection and try again.</p>
                <button type="button" class="btn btn-outline btn-sm mt-4" data-notification-retry>
                    Try again
                </button>
            </div>

            {{-- Pagination --}}
            <div class="border-t border-base-200 px-5 py-4 text-center sm:px-6">
                <button type="button" class="btn btn-ghost btn-sm" data-notification-load-more hidden>
                    Load older notifications
                </button>
            </div>
        </div>
    </div>

    {{-- Row template. Kept in Blade so the row structure stays visible with the page. --}}
    <template id="notification-row-template">
        <details class="group border-b border-base-200/70 last:border-b-0" data-notification-row>
            <summary class="flex cursor-pointer list-none items-start gap-3 px-5 py-4 transition-colors hover:bg-base-200/60 sm:px-6 [&::-webkit-details-marker]:hidden">
                <img data-row-actor class="h-10 w-10 shrink-0 rounded-full object-cover" alt="" hidden>

                <span data-row-icon-wrap class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-base-200" hidden>
                    <i data-row-icon class="h-5 w-5 text-base-content/70"></i>
                </span>

                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span data-row-title class="text-sm font-medium leading-snug"></span>
                        <span data-row-audience class="badge badge-xs badge-outline" hidden></span>
                    </span>
                    <span data-row-preview class="mt-0.5 block truncate text-xs text-base-content/60"></span>
                    <span data-row-time class="mt-1 block text-[11px] text-base-content/50"></span>
                </span>

                <span data-row-unread class="mt-2 h-2 w-2 shrink-0 rounded-full bg-primary" aria-label="Unread"></span>

                <i data-lucide="chevron-down" class="mt-2 h-4 w-4 shrink-0 text-base-content/40 transition-transform group-open:rotate-180" aria-hidden="true"></i>
            </summary>

            <div class="border-t border-base-200/50 bg-base-200/30 px-5 py-4 sm:px-6 sm:pl-18">
                <p data-row-body class="text-sm leading-relaxed text-base-content/80" hidden></p>
                <dl data-row-details class="mt-3 grid gap-2 sm:grid-cols-2"></dl>
                <p data-row-empty class="mt-2 text-sm text-base-content/50" hidden>
                    No further details for this notification.
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <a data-row-actor-link class="link link-hover text-xs font-medium text-base-content/70" hidden>
                        Visit their profile
                    </a>

                    <button data-row-message type="button" class="btn btn-outline btn-xs gap-1" hidden>
                        <i data-lucide="message-circle" class="h-3.5 w-3.5"></i>
                        <span>Message</span>
                    </button>
                </div>

                <a data-row-action class="btn btn-primary btn-sm mt-4" hidden>
                    <span data-row-action-label></span>
                    <i data-lucide="chevron-right" class="h-4 w-4"></i>
                </a>
            </div>
        </details>
    </template>

    @push('meta')
        <meta name="notification-read-url" content="{{ route('notifications.read', ['notification' => '__ID__']) }}">
    @endpush

    @push('scripts')
        @vite('resources/js/notifications/page.js')
    @endpush
</x-layout>
