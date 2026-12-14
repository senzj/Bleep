@props([
    'bleep',
    'showCommentsButton' => true,
    'hasReposted' => false,
    'totalRepostCount' => 0,
    'shareCount' => 0,
    'gridClass' => 'grid-cols-2',
])

@php
    $showCommentsButton = filter_var($showCommentsButton, FILTER_VALIDATE_BOOLEAN);
    $likeCount = $bleep->likeCount();
    $commentCount = $bleep->commentCount();
    $isLiked = Auth::check() && $bleep->isLikedBy(Auth::user());
@endphp

<div class="grid {{ $gridClass }} items-center gap-2 pt-2 border-t border-base-300 text-sm min-h-10">

    {{-- Likes --}}
    <div class="flex items-center justify-center">
        <form method="POST" action="/bleeps/{{ $bleep->id }}/like" class="like-form inline-flex">
            @csrf
            <button type="submit"
                class="btn btn-ghost btn-xs h-8 min-h-8 leading-none whitespace-nowrap gap-1 group like-btn {{ $isLiked ? 'text-red-600' : '' }}"
                data-bleep-id="{{ $bleep->id }}"
                aria-pressed="{{ $isLiked ? 'true' : 'false' }}">
                <i data-lucide="heart" class="w-5 h-5 align-middle group-hover:scale-110 transition-transform heart-icon"></i>
                <i data-lucide="heart-crack" class="w-5 h-5 align-middle group-hover:scale-110 transition-transform heart-icon-broken" aria-hidden="true"></i>
                <span class="inline sm:hidden text-xs like-count align-middle" data-bleep-id="{{ $bleep->id }}">
                    {{ $likeCount }}
                </span>
                <span class="hidden sm:inline text-xs like-text whitespace-nowrap align-middle">
                    @if ($isLiked)
                        {{ $likeCount }} {{ $likeCount === 1 ? 'Liked' : 'Likes' }}
                    @else
                        {{ $likeCount }} {{ $likeCount === 1 ? 'Like' : 'Likes' }}
                    @endif
                </span>
            </button>
        </form>
    </div>

    {{-- Comments --}}
    @if($showCommentsButton)
        <div class="flex items-center justify-center">
            <button
                x-data
                @click.prevent="$dispatch('open-comments', { bleepId: '{{ $bleep->id }}' })"
                data-bleep-id="{{ $bleep->id }}"
                class="btn btn-ghost btn-xs h-8 min-h-8 leading-none whitespace-nowrap gap-1 text-base-content/70 hover:bg-blue-100/50 hover:text-blue-600 transition-colors group comment-btn">
                <i data-lucide="message-circle" class="w-5 h-5 align-middle group-hover:scale-110 transition-transform"></i>
                <span class="inline sm:hidden text-xs align-middle">{{ $commentCount }}</span>
                <span class="hidden sm:inline text-xs whitespace-nowrap align-middle">
                    {{ $commentCount }} {{ $commentCount === 1 ? 'Comment' : 'Comments' }}
                </span>
            </button>
        </div>
    @endif

    {{-- Repost --}}
    @auth
        <div class="flex items-center justify-center">
            <button type="button"
                data-bleep-id="{{ $bleep->id }}"
                data-reposted="{{ $hasReposted ? '1' : '0' }}"
                class="btn btn-ghost btn-xs h-8 min-h-8 leading-none whitespace-nowrap gap-1 group repost-btn
                    {{ $hasReposted ? 'text-green-700 dark:text-green-500 hover:bg-red-100 hover:text-red-600' : 'text-base-content/70 hover:bg-green-50 hover:text-green-600' }}">
                <i data-lucide="repeat" class="w-5 h-5 align-middle transition-transform duration-200 group-hover:scale-110 repost-icon"></i>
                <span class="inline sm:hidden text-xs repost-meta-mobile align-middle" data-bleep-id="{{ $bleep->id }}">
                    {{ $totalRepostCount }}
                </span>
                <span class="hidden sm:inline text-xs repost-text whitespace-nowrap align-middle" data-bleep-id="{{ $bleep->id }}">
                    <span class="repost-count mr-0.5" data-bleep-id="{{ $bleep->id }}">{{ $totalRepostCount }}</span>
                    <span class="repost-text-label">{{ $hasReposted ? 'Reposted' : 'Repost' }}</span>
                    <span class="unrepost-text-label hidden">Remove</span>
                </span>
            </button>
        </div>
    @endauth

    {{-- Share --}}
    {{-- Hooks use data attributes, not class names: cosmetic ad-block filters hide .share-text/.share-count on the live site. --}}
    <div class="flex items-center justify-center">
        <button type="button"
            id="share-btn-{{ $bleep->id }}"
            data-bleep-id="{{ $bleep->id }}"
            onclick="window.dispatchEvent(new CustomEvent('open-share-modal', { detail: { bleepId: '{{ $bleep->id }}' } }))"
            title="Share"
            class="btn btn-ghost btn-xs h-8 min-h-8 leading-none whitespace-nowrap gap-1 group hover:bg-yellow-300/20 hover:text-yellow-600">
            <i data-lucide="forward" class="w-5 h-5 align-middle transition-transform duration-200 group-hover:scale-110 group-hover:text-yellow-600"></i>
            <span class="inline sm:hidden text-xs align-middle" data-bleep-share="count" data-bleep-id="{{ $bleep->id }}">
                {{ $shareCount }}
            </span>
            <span class="hidden sm:inline text-xs whitespace-nowrap align-middle" data-bleep-share="label" data-bleep-id="{{ $bleep->id }}">
                {{ $shareCount }} {{ $shareCount === 1 ? 'Share' : 'Shares' }}
            </span>
        </button>
    </div>

</div>
