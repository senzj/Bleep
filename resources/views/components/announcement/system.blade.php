@auth
    @php
        $changelog = app(\App\Services\System\Changelog::class);
        $latestRelease = $changelog->latest();
        $currentVersion = $changelog->currentVersion();
        $latestBulletin = $changelog->bulletinLatest();
        $bulletinVersion = $changelog->bulletinVersion();

        // Reverb powers live notifications. Without it the bell falls back to a
        // five-minute poll, and the announcement should say so plainly.
        $realtimeNotifications = config('broadcasting.default') === 'reverb'
            && filled(config('broadcasting.connections.reverb.key'));
    @endphp

    {{-- Small, expandable sticky notes. They sit beside the feed on wide
         screens and above it on phones, so system news never takes over. --}}
    <div class="space-y-2" data-announcement-root>
        <details class="group sticky-note sticky-note--warning" data-announcement="warning" data-announcement-reset-hours="24">
            <summary class="sticky-note__summary">
                <i data-lucide="alert-triangle" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
                <span class="min-w-0 flex-1 font-semibold leading-snug">Hosting limitations</span>
                <i data-lucide="chevron-down" class="sticky-note__chevron h-4 w-4 shrink-0" aria-hidden="true"></i>
            </summary>

            <div class="sticky-note__body text-xs leading-relaxed">
                <p>Some features may be unavailable:</p>
                <ul class="mt-1.5 list-disc space-y-1 pl-4">
                    <li>Editing posts, profile and password</li>
                    <li>Media uploads may be corrupted or unavailable</li>
                    <li>
                        @if ($realtimeNotifications)
                            Notifications arrive live when the realtime connection is available; otherwise the bell refreshes every five minutes
                        @else
                            Realtime notifications are unavailable on this host — the bell refreshes every five minutes
                        @endif
                    </li>
                    <li>Chat may be unavailable</li>
                </ul>
            </div>
        </details>

        @if ($latestRelease)
            <details class="group sticky-note sticky-note--info" data-announcement="update" data-announcement-key="update-{{ $currentVersion }}-bulletin-{{ $bulletinVersion }}">
                <summary class="sticky-note__summary">
                    <i data-lucide="sparkles" class="h-4 w-4 shrink-0" aria-hidden="true"></i>
                    <span class="min-w-0 flex-1 font-semibold leading-snug">What's New</span>
                    <span class="badge badge-xs badge-ghost">v{{ $currentVersion }}</span>
                    <i data-lucide="chevron-down" class="sticky-note__chevron h-4 w-4 shrink-0" aria-hidden="true"></i>
                </summary>

                <div class="sticky-note__body text-xs leading-relaxed">
                    <p class="font-semibold">System Update v{{ $currentVersion }}: {{ $latestRelease['title'] }}</p>
                    <p class="mt-1">{{ $latestRelease['summary'] ?? '' }}</p>
                    <p class="mt-1 text-base-content/60">
                        Bulletin board patch: v{{ $bulletinVersion }}@if ($latestBulletin) — {{ $latestBulletin['title'] }}@endif
                    </p>
                    <a href="{{ route('settings.system') }}" class="link link-hover mt-2 inline-block font-medium">
                        See what's new
                    </a>
                </div>
            </details>
        @endif
    </div>
@endauth
