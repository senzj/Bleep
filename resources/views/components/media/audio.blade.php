@once
    @push('scripts')
        @vite([
            'resources/js/bleep/posts/media/audio.js',
        ])
    @endpush
@endonce

@props([
    'src',
    'mime',
    'audioId'         => null,
    'downloadUrl'     => null,
    'downloadName'    => null,
    'alt'             => '',
    'nsfw'            => false,
    'mediaId'         => null,
    'duration'        => null,
    'durationSeconds' => null,
    'miniTitle'       => null,
    'miniSubtitle'    => null,
    'posterName'      => null,
    'posterHandle'    => null,
    'posterAvatar'    => null,
    'allowDownload'   => false,
    // 'default' | 'player' | 'compact' | 'wave' | 'retro'. When null, the viewer's saved choice is used.
    'variant'         => null,
])

@php
    $audioId = $audioId ?: ('audio-' . uniqid());

    // Show the real total length before the file is loaded (audio is preload="none").
    $totalSeconds = (int) round((float) $durationSeconds);
    $totalLabel = $totalSeconds > 0
        ? sprintf('%d:%02d', intdiv($totalSeconds, 60), $totalSeconds % 60)
        : ($duration ?: '0:00');

    $title    = $miniTitle ?: ($alt ?: 'Audio');
    $subtitle = $miniSubtitle ?: $posterName;

    // ── Variant resolution ─────────────────────────────────────────────
    // Explicit prop > viewer preference > site default > 'default'.
    // data_get() is safe even if the user model has no such attribute.
    $variants = ['default', 'player', 'compact', 'wave', 'retro'];
    $variant  = $variant
        ?: (auth()->user()?->getPreferences()->audio_player_style
            ?: config('bleep.audio_player_style', 'default'));

    if (! in_array($variant, $variants, true)) {
        $variant = 'default';
    }

    // Outer card per variant.
    $shell = match ($variant) {
        'player'  => 'mt-2 w-full max-w-full rounded-xl border border-base-300 bg-base-200/60 p-1.5 pr-2',
        'compact' => 'mt-2 w-full max-w-full rounded-full border border-base-300 bg-base-200/60 py-1 pl-1 pr-2.5',
        'wave'    => 'mt-2 w-full max-w-full rounded-2xl border border-base-300 bg-base-100 px-3 py-2.5 shadow-sm',
        'retro'   => 'mt-2 mb-1 mr-1 w-full max-w-full border-2 border-base-content bg-base-100 font-mono shadow-[3px_3px_0_0_currentColor]',
        default   => 'mt-2 rounded-xl border border-base-300 bg-base-200', // original design
    };

    // Look of the shared actions partial. Every variant gets the SAME controls;
    // only the skin (and spacing) changes.
    $ui = match ($variant) {
        'retro' => [
            'gap'    => 'gap-1',
            'icon'   => 'btn btn-xs btn-square rounded-none border border-base-content bg-base-100 hover:bg-primary hover:text-primary-content',
            'speed'  => 'btn btn-xs rounded-none border border-base-content bg-base-100 px-1.5 font-mono hover:bg-primary hover:text-primary-content',
            'popup'  => 'rounded-none border-2 border-base-content bg-base-100 shadow-[2px_2px_0_0_currentColor]',
            'option' => 'rounded-none',
        ],
        default => [
            'gap'    => 'gap-0.5',
            'icon'   => 'btn btn-ghost btn-xs btn-circle',
            'speed'  => 'btn btn-ghost btn-xs px-1.5 font-mono',
            'popup'  => 'rounded-xl border border-base-300 bg-base-100 shadow-lg',
            'option' => 'rounded-lg',
        ],
    };
@endphp

<div class="{{ $shell }}" data-audio-variant="{{ $variant }}" data-bleep-media data-audio-player
    @if($miniTitle) data-media-title="{{ $miniTitle }}" @endif
    @if($miniSubtitle) data-media-subtitle="{{ $miniSubtitle }}" @endif
    @if($posterName) data-media-poster="{{ $posterName }}" @endif
    @if($posterHandle) data-media-poster-handle="{{ $posterHandle }}" @endif
    @if($posterAvatar) data-media-poster-avatar="{{ $posterAvatar }}" @endif
>
    {{-- Layout for the chosen variant. Each partial inherits the variables above. --}}
    @include('partials.bleep-media.audio.' . $variant)

    {{-- Hidden Audio Element --}}
    <audio class="hidden audio-element"
           id="{{ $audioId }}"
           preload="none"
           data-src="{{ $src }}"
           @if($mediaId) data-media-id="{{ $mediaId }}" @endif
           @if($durationSeconds) data-duration-seconds="{{ $durationSeconds }}" @endif>
    </audio>
</div>
