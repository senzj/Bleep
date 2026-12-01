@auth
    @php
        $viewer = Auth::user();

        // "Online now" is session-based: the database session store already
        // records the last request per signed-in member, so no realtime
        // transport is needed. Mutual follows make it a friends list.
        $mutualIds = $viewer->following()
            ->whereIn('users.id', $viewer->followers()->select('users.id'))
            ->pluck('users.id');

        $onlineIds = \Illuminate\Support\Facades\DB::table('sessions')
            ->whereIn('user_id', $mutualIds->all())
            ->where('last_activity', '>=', now()->subMinutes(5)->timestamp)
            ->distinct()
            ->pluck('user_id')
            ->all();

        $onlineFriends = \App\Models\User::query()
            ->whereIn('id', $onlineIds)
            ->whereKeyNot($viewer->id)
            ->whereDoesntHave('preferences', fn ($query) => $query->where('hide_online_status', true))
            ->orderBy('dname')
            ->limit(8)
            ->get(['id', 'username', 'dname', 'profile_picture']);
    @endphp

    <aside id="home-side-panel" class="space-y-3">
        <x-announcement.banner flush />

        {{-- Online friends --}}
        <section class="card bg-base-100 border border-base-200 shadow-sm" aria-labelledby="online-friends-title">
            <div class="card-body gap-3 p-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="online-friends-title" class="card-title text-sm">Online now</h2>
                    <span class="badge badge-xs badge-success badge-outline">{{ $onlineFriends->count() }}</span>
                </div>

                @forelse ($onlineFriends as $friend)
                    <a href="{{ route('user.profile', $friend->username) }}"
                       class="flex items-center gap-3 rounded-lg px-1 py-1 transition-colors hover:bg-base-200">
                        <span class="relative shrink-0">
                            <x-subcomponents.avatar :user="$friend" :size="8" />
                            <span class="absolute -bottom-0.5 -right-0.5 size-2.5 rounded-full border-2 border-base-100 bg-success" aria-hidden="true"></span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{ $friend->dname }}</span>
                            <span class="block truncate text-xs text-base-content/60">{{ '@'.$friend->username }}</span>
                        </span>
                    </a>
                @empty
                    <p class="text-sm text-base-content/60">No friends online right now.</p>
                @endforelse
            </div>
        </section>

        {{-- Trending today (placeholder until the ranking lands) --}}
        <section class="card bg-base-100 border border-base-200 shadow-sm" aria-labelledby="trending-title">
            <div class="card-body gap-2 p-4">
                <h2 id="trending-title" class="card-title text-sm">Trending today</h2>
                <p class="text-sm text-base-content/60">
                    Trending bleeps will appear here once there is enough activity to rank.
                </p>
            </div>
        </section>
    </aside>
@endauth
