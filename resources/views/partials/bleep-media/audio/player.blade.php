{{-- Variant: player — mini media player. [play tile] [title + progress] [actions].
     Always one row (~52px), only the middle column shrinks. --}}
<div class="flex items-center gap-2">

    {{-- Play / Pause tile --}}
    <button type="button"
            class="audio-play-btn btn btn-primary h-10 min-h-0 w-10 shrink-0 rounded-lg p-0 shadow-sm transition-transform active:scale-95 touch-manipulation"
            data-audio-id="{{ $audioId }}"
            aria-label="Play audio">
        <span class="play-icon pointer-events-none inline-flex items-center justify-center"><i data-lucide="play" class="pointer-events-none ml-0.5 h-4 w-4 fill-current"></i></span>
        <span class="pause-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><i data-lucide="pause" class="pointer-events-none h-4 w-4 fill-current"></i></span>
        <span class="loading-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><span class="loading loading-spinner loading-xs"></span></span>
    </button>

    {{-- Info + progress --}}
    <div class="min-w-0 flex-1">
        <div class="flex items-baseline justify-between gap-2 leading-tight">
            <p class="min-w-0 truncate text-xs font-semibold">
                {{ $title }}
                @if($subtitle)
                    <span class="font-normal text-base-content/50">· {{ $subtitle }}</span>
                @endif
            </p>
            <p class="shrink-0 font-mono text-[10px] tabular-nums text-base-content/60">
                <span class="audio-current-time" data-audio-id="{{ $audioId }}">0:00</span><span class="mx-px opacity-50">/</span><span class="audio-total-time" data-audio-id="{{ $audioId }}">{{ $totalLabel }}</span>
            </p>
        </div>

        {{-- Outer element is a taller touch target; the inner bar is the visible track. --}}
        <div class="group relative flex h-4 cursor-pointer touch-none select-none items-center"
             data-audio-progress-track>
            <div class="relative h-1 w-full rounded-full bg-base-300 transition-[height] duration-150 group-hover:h-1.5">
                <div class="audio-buffered absolute inset-y-0 left-0 rounded-full bg-base-content/15 w-0"></div>
                <div class="audio-progress absolute inset-y-0 left-0 rounded-full bg-primary transition-[width] duration-150 ease-linear w-0">
                    <span class="absolute right-0 top-1/2 h-2.5 w-2.5 -translate-y-1/2 translate-x-1/2 rounded-full bg-primary opacity-0 shadow transition-opacity group-hover:opacity-100 group-active:opacity-100"></span>
                </div>
            </div>
        </div>
    </div>

    {{-- Shared actions (owns the [data-audio-actions] wrapper) --}}
    @include('partials.bleep-media.audio.actions')
</div>
