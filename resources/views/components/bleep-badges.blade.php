@props([
    'bleep',
    'size' => 'sm',
])

@php
    $user = $bleep->user;
    $showBadges = ! $bleep->is_anonymous && $user !== null;

    $verifiedIconSizes = [
        'xs' => 'w-3 h-3',
        'sm' => 'w-4 h-4',
        'md' => 'w-5 h-5',
        'lg' => 'w-6 h-6',
    ];

    $verifiedIconSize = $verifiedIconSizes[$size] ?? $verifiedIconSizes['sm'];
@endphp

@if ($showBadges)
    <div {{ $attributes->class(['flex gap-1 items-center']) }} data-bleep-badges="{{ $bleep->id }}">
        <x-role-badge :role="$user->role" :size="$size" />

        @if ($user->is_verified)
            <span class="verified-badge shrink-0" title="Verified account" aria-label="Verified account" role="img">
                <i data-lucide="badge-check" class="{{ $verifiedIconSize }} text-blue-500" aria-hidden="true"></i>
            </span>
        @endif
    </div>
@endif
