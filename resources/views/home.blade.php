@push('scripts')
    @vite([
        'resources/js/bleep/posts/post.js',
        'resources/js/bleep/modals/posts/edit.js',
        'resources/js/bleep/posts/infinitescroll.js',
        'resources/js/bleep/posts/send_notif.js',
        'resources/js/ui/mobile.js',
    ])
@endpush

@push('meta')
    <meta name="auth" content="{{ Auth::check() ? 'true' : 'false' }}" />
    <meta name="anonymity-enabled" content="{{ config('app.anonymity', true) ? 'true' : 'false' }}" />
    @auth
        @php
            $userAvatar = '/images/avatar/default.jpg';
            $usr = Auth::user();
            $avatarPath = $usr->profile_picture ?? null;
            if ($avatarPath) {
                $userAvatar = asset('storage/' . $avatarPath);
            }
        @endphp
        <meta name="user-avatar" content="{{ $userAvatar }}" />
    @endauth

@endpush

<x-layout>
    <x-slot:title>Home</x-slot:title>

    @php
        // Guests get a single, centered feed column plus an announcement rail
        // on wide screens. No notification column or empty panel is rendered.
        $guest = ! Auth::check();

        $navLayout = 'horizontal';
        if (! $guest) {
            $navLayout = Auth::user()->getNavLayout();
        }

        $vertical = ! $guest && $navLayout === 'vertical';
    @endphp

    {{-- Vertical navbar: [spacer | feed | merged panels] on xl, [feed | merged panels] on lg.
         xl:pr-58 equals the sidebar width (w-58) so the feed lands on the true screen center. --}}
    <div class="grid grid-cols-1 gap-2 lg:gap-3 {{ $guest
        ? 'mx-auto mt-7 w-full max-w-160 xl:max-w-none xl:grid-cols-[minmax(0,1fr)_minmax(0,40rem)_minmax(0,1fr)]'
        : ($vertical
            ? 'lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_minmax(0,40rem)_minmax(0,1fr)] xl:pr-58 mt-7'
            : 'lg:grid-cols-12') }}">

        @auth
            @unless ($vertical)
                {{-- Horizontal layout: system notes live beside the feed, so
                     they never add a row above the centre column. --}}
                <div class="hidden lg:block order-1 lg:order-1 lg:col-span-3 lg:col-start-1 lg:row-start-1" id="left-panel">
                    <x-announcement.system />
                </div>
            @endunless
        @endauth

        {{-- Center panel - main content --}}
        <div class="{{ $guest
            ? 'min-w-0 xl:col-start-2 xl:row-start-1'
            : ($vertical
                ? 'order-1 lg:order-0 lg:col-start-1 lg:row-start-1 xl:col-start-2'
                : 'order-2 lg:order-2 lg:col-span-6 lg:col-start-4 lg:row-start-1') }}" id="center-panel">

            @auth
                @if ($vertical)
                    {{-- Vertical layout: system notes above the feed; the right
                         column below carries the banner and online friends.
                         Phones hide them so the feed starts at the top. --}}
                    <div class="mb-3 hidden lg:block">
                        <x-announcement.system />
                    </div>
                @endif
            @endauth

            {{-- Feed panel: post form + bleeps (toggled as a single unit on mobile) --}}
            <div id="feed-panel">
                {{-- Post Form --}}
                @auth
                    @php
                        $composerPreferences = Auth::user()->getPreferences();
                        $composerIsPrivate = (bool) ($composerPreferences?->private_profile ?? false);
                        $composerVisibilityOptions = $composerIsPrivate
                            ? [\App\Enums\BleepVisibility::Followers, \App\Enums\BleepVisibility::OnlyMe]
                            : \App\Enums\BleepVisibility::cases();
                        $composerVisibilityDefault = $composerIsPrivate
                            ? \App\Enums\BleepVisibility::Followers
                            : \App\Enums\BleepVisibility::Everyone;
                        $composerVisibility = \App\Enums\BleepVisibility::tryFrom((string) old('visibility', $composerVisibilityDefault->value))
                            ?? $composerVisibilityDefault;
                        if (! in_array($composerVisibility, $composerVisibilityOptions, true)) {
                            $composerVisibility = $composerVisibilityDefault;
                        }
                    @endphp
                    <div class="card bg-base-100">
                        <div class="card-body rounded-lg">

                            <form method="POST" action="/bleeps" enctype="multipart/form-data" id="bleep-form">
                                @csrf
                                <div class="form-control w-full">
                                    <textarea
                                        name="message"
                                        placeholder="What's on your mind? Share them with a bleep!"
                                        class="textarea textarea-bordered rounded-lg w-full resize-none placeholder:text-lg @error('message') textarea-error @enderror"
                                        rows="2"
                                        maxlength="{{ \App\Models\Bleep::MAX_MESSAGE_LENGTH }}"
                                    ></textarea>

                                    {{-- Keep the limit visible on phones, where
                                         the composer otherwise gives no clue
                                         when a longer post is near the cap. --}}
                                    <div class="mt-1 flex justify-end text-xs text-base-content/50" aria-live="polite">
                                        <span><span id="bleep-char-count">0</span>/{{ \App\Models\Bleep::MAX_MESSAGE_LENGTH }}</span>
                                    </div>
                                </div>

                                {{-- hidden media input (single trigger button will open this) --}}
                                <input
                                    id="bleep-media-input"
                                    type="file"
                                    name="media[]"
                                    class="hidden"
                                    multiple
                                    accept="{{ config('media.accept') }}"
                                />

                                {{-- preview grid --}}
                                <div id="bleep-media-preview" class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2"></div>

                                {{-- upload progress --}}
                                <div id="upload-progress" class="mt-3 hidden">
                                    <div class="flex items-center gap-2">
                                        <progress id="upload-progress-bar" class="progress progress-primary flex-1" value="0" max="100"></progress>
                                        <span id="upload-progress-percent" class="text-xs w-10 text-right">0%</span>
                                        <button type="button" id="upload-cancel-btn" class="btn btn-ghost btn-xs gap-1 text-error">
                                            <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                            Cancel
                                        </button>
                                    </div>
                                    <div id="upload-status" class="text-xs mt-1 text-base-content/60">Starting upload</div>
                                </div>

                                <div class="mt-1 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

                                    {{-- Left buttons (keep as first column on desktop, but render inline controls on mobile) --}}
                                    <div class="flex w-full sm:w-auto items-center justify-end sm:space-y-5 gap-3">
                                        <div class="flex flex-wrap items-center gap-3 sm:gap-6">

                                            {{-- Visibility: who can see this bleep --}}
                                            <div class="flex items-center gap-1 min-w-0">
                                                <span id="post-visibility-icon"
                                                      data-visibility-icon="{{ $composerVisibility->icon() }}"
                                                      class="hidden sm:flex p-2 rounded-full bg-base-400 transition-colors duration-150"
                                                      title="Who can see this bleep" aria-hidden="true">
                                                    <i data-lucide="{{ $composerVisibility->icon() }}" class="w-5 h-5"></i>
                                                </span>
                                                <label for="post-visibility" class="sr-only">Who can see this bleep</label>
                                                <select id="post-visibility"
                                                        name="visibility"
                                                        class="select select-bordered select-sm rounded-full text-xs h-9 min-h-9 px-3 bg-base-200/60 border-base-300"
                                                        title="Who can see this bleep"
                                                        aria-label="Who can see this bleep">
                                                    @foreach ($composerVisibilityOptions as $option)
                                                        <option value="{{ $option->value }}" @selected($option === $composerVisibility)>
                                                            {{ $option->label() }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            {{-- Anonymous: icon/label + toggle --}}
                                            @if (config('app.anonymity', true))
                                                <div class="flex items-center gap-1">
                                                    <label for="post-anonymous-toggle" class="flex items-center gap-2 cursor-pointer select-none">
                                                        <span id="post-anonymous-icon" class="p-2 rounded-full bg-base-400 transition-colors duration-150" title="Post anonymously" aria-hidden="true">
                                                            <i data-lucide="hat-glasses" class="w-5 h-5"></i>
                                                        </span>
                                                    </label>
                                                    <input id="post-anonymous-toggle"
                                                        name="is_anonymous"
                                                        type="checkbox"
                                                        value="1"
                                                        class="toggle toggle-sm"
                                                        {{ old('is_anonymous') ? 'checked' : '' }}>
                                                </div>
                                            @endif

                                            {{-- NSFW: icon/label + toggle --}}
                                            <div class="flex items-center gap-1">
                                                <label for="post-nsfw-toggle" class="flex items-center gap-2 cursor-pointer select-none">
                                                    <span id="post-nsfw-icon" class="p-2 rounded-full bg-base-400 transition-colors duration-150" title="Marked as NSFW" aria-hidden="true">
                                                        <i data-lucide="eye-off" class="w-5 h-5"></i>
                                                    </span>
                                                </label>
                                                <input id="post-nsfw-toggle"
                                                       name="is_nsfw"
                                                       type="checkbox"
                                                       value="1"
                                                       class="toggle toggle-sm"
                                                       {{ old('is_nsfw') ? 'checked' : '' }}>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Right buttons (remains second row on mobile because parent is flex-col on small screens) --}}
                                    <div class="flex flex-col sm:flex-row items-center justify-end gap-2 w-full sm:w-auto">
                                        <div class="flex w-full sm:w-auto justify-between gap-2">

                                            {{-- Add media button --}}
                                            <button type="button" id="open-media-picker" class="btn btn-ghost btn-sm flex-1 sm:flex-none justify-center border border-base-300 shadow-lg">
                                                <i data-lucide="image-plus" class="w-4 h-4 mr-1"></i>
                                                Add media

                                                <span id="bleep-media-count" class="badge badge-neutral badge-sm ml-2 hidden"></span>
                                            </button>

                                            {{-- Submit post --}}
                                            <button type="submit" class="btn btn-primary btn-sm flex-1 sm:flex-none justify-center shadow-lg" id="post-submit-btn">
                                                <i data-lucide="send" class="w-4 h-4"></i>
                                                Post
                                            </button>

                                        </div>
                                    </div>

                                </div>

                            </form>
                        </div>
                    </div>
                @endauth

                {{-- Bleep feed --}}
                <div>
                    {{-- Sticky top Bleep Sort --}}
                    @auth
                        <div class="feed-tabs sticky {{ $navLayout === 'horizontal' ? 'top-20' : 'top-1' }} z-20 mt-3 border border-base-200 px-1 py-1 bg-base-100/95 backdrop-blur rounded-sm shadow-sm">
                            <div class="flex gap-2 w-full" role="tablist" aria-label="Main tabs">
                                {{-- Shows For You Page --}}
                                <button type="button" class="flex-1 btn btn-sm btn-ghost data-tab-active" data-tab="bleep" aria-controls="bleeps-container" aria-selected="true">For You</button>

                                {{-- Shows Followings Bleep Only --}}
                                <button type="button" class="flex-1 btn btn-sm btn-ghost" data-tab="following" aria-controls="following-container" aria-selected="false">Following</button>

                                {{-- Shows Friends Bleep Only --}}
                                <button type="button" class="flex-1 btn btn-sm btn-ghost" data-tab="friends" aria-controls="friends-container" aria-selected="false">Friends</button>
                            </div>
                        </div>
                    @endauth

                    {{-- For You --}}
                    <div id="bleeps-container" class="space-y-4 mt-1" data-tab-panel="bleep"
                        data-page="{{ $bleeps->currentPage() + 1 }}"
                        data-has-more="{{ $bleeps->hasMorePages() ? 'true' : 'false' }}"
                        style="overflow-anchor: auto;">
                        @php
                            $supportPromoAt = \App\Support\SupportPromo::position($bleeps->count());
                        @endphp
                        @forelse ($bleeps as $bleep)
                            @if ($supportPromoAt === $loop->index)
                                <x-announcement.support />
                            @endif
                            <x-bleep :bleep="$bleep" />
                        @empty
                            <div class="hero py-12">
                                <div class="hero-content text-center">
                                    <div>
                                        <i data-lucide="inbox" class="w-16 h-16 mx-auto text-base-content-100"></i>
                                        <p class="mt-4 text-base-content">No bleeps yet. Be the first to share!</p>
                                    </div>
                                </div>
                            </div>
                        @endforelse
                    </div>

                    {{-- Following — fetched on first visit to keep the home payload small --}}
                    <div id="following-container" class="space-y-4 mt-1 hidden" data-tab-panel="following" aria-hidden="true"
                        @auth data-tab-lazy="true" data-page="1" data-has-more="true" @endauth>
                        @auth
                            <div class="hero py-12" data-tab-loading>
                                <div class="hero-content text-center">
                                    <div>
                                        <span class="loading loading-spinner loading-lg text-primary"></span>
                                        <p class="mt-3 text-base-content/60">Fetching posts from people you follow</p>
                                    </div>
                                </div>
                            </div>
                            <div class="hero py-12 hidden" data-tab-empty>
                                <div class="hero-content text-center">
                                    <div>
                                        <i data-lucide="users" class="w-16 h-16 mx-auto text-base-content-100"></i>
                                        <p class="mt-4 text-base-content">No posts from people you follow yet.</p>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="hero py-12">
                                <div class="hero-content text-center">
                                    <div>
                                        <i data-lucide="log-in" class="w-16 h-16 mx-auto text-base-content-100"></i>
                                        <p class="mt-4 text-base-content">Sign in to see followed posts.</p>
                                    </div>
                                </div>
                            </div>
                        @endauth
                    </div>

                    {{-- Friends — fetched on first visit --}}
                    <div id="friends-container" class="space-y-4 mt-1 hidden" data-tab-panel="friends" aria-hidden="true"
                        @auth data-tab-lazy="true" data-page="1" data-has-more="true" @endauth>
                        @auth
                            <div class="hero py-12" data-tab-loading>
                                <div class="hero-content text-center">
                                    <div>
                                        <span class="loading loading-spinner loading-lg text-primary"></span>
                                        <p class="mt-3 text-base-content/60">Fetching posts from your mutuals</p>
                                    </div>
                                </div>
                            </div>
                            <div class="hero py-12 hidden" data-tab-empty>
                                <div class="hero-content text-center">
                                    <div>
                                        <i data-lucide="user-check" class="w-16 h-16 mx-auto text-base-content-100"></i>
                                        <p class="mt-4 text-base-content">No posts from mutuals yet.</p>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="hero py-12">
                                <div class="hero-content text-center">
                                    <div>
                                        <i data-lucide="log-in" class="w-16 h-16 mx-auto text-base-content-100"></i>
                                        <p class="mt-4 text-base-content">Sign in to see friends posts.</p>
                                    </div>
                                </div>
                            </div>
                        @endauth
                    </div>

                    {{-- Loading indicator --}}
                    <div id="loading-indicator" class="hidden text-center py-8">
                        <span class="loading loading-spinner loading-lg text-primary"></span>
                        <p class="mt-2 text-base-content/60">Loading more bleeps</p>
                    </div>

                    {{-- End of content indicator --}}
                    <div id="end-of-content" class="hidden text-center py-8">

                        {{-- End of content message --}}
                        <div>
                            <i data-lucide="party-popper" class="w-8 h-8 mx-auto text-base-content"></i>
                            <button
                                type="button"
                                data-end-message
                                class="mt-2 text-base-content/60 hover:text-base-content transition-colors"
                                title="Show another ending"
                            >That is everything for now.</button>
                        </div>

                        {{-- Copyright notice --}}
                        <p class="mt-4 text-sm text-base-content/40">
                            &copy; {{ date('Y') }} Bleep. All rights reserved.
                        </p>
                    </div>

                    {{-- Infinite scroll trigger --}}
                    <div id="infinite-scroll-trigger"></div>
                </div>
            </div>

        </div>

        @guest
            {{-- Guests have no side panel, so on wide screens the server
                 announcement takes the right column beside the centered feed.
                 Below xl it stacks above the feed; phones hide it. --}}
            <div class="order-first mb-3 hidden lg:block xl:order-none xl:col-start-3 xl:row-start-1 xl:mb-0 xl:ml-auto xl:max-w-sm">
                <x-announcement.banner flush />
            </div>
        @endguest

        @auth
            {{-- Right panel: banner, online friends and trending. In the
                 horizontal layout it is the third column; in the vertical
                 layout it is the second content column. --}}
            <div class="{{ $vertical
                ? 'hidden lg:block order-2 lg:order-2 lg:col-start-2 lg:row-start-1 xl:col-start-3'
                : 'hidden lg:block order-3 lg:order-3 lg:col-span-3 lg:col-start-10 lg:row-start-1' }}" id="right-panel">
                <x-home.side-panel />
            </div>
        @endauth
    </div>

</x-layout>

{{-- load modals once --}}
@once
    {{-- Media Bleep Modal --}}
    <x-subcomponents.bleeps.mediamodal />

    {{-- Edit Bleep Modal --}}
    <x-modals.posts.edit />

    {{-- Comments Bleep Modal --}}
    <x-modals.posts.comments />

    {{-- Share Bleep Modal --}}
    <x-modals.posts.share />
@endonce
