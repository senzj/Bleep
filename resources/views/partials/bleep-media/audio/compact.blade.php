{{-- Variant: compact — a minimal pill: [play] [time ─ track ─ time] [actions].
     No title. It now carries the SAME actions as every other variant (speed,
     volume + slider popup, download, injected background controls); to make
     room, the total-time label is hidden on very small screens. --}}
<div class="flex items-center gap-1.5">

    {{-- Play / Pause --}}
    <button type="button"
            class="audio-play-btn btn btn-primary btn-circle h-8 min-h-0 w-8 shrink-0 p-0 transition-transform active:scale-95 touch-manipulation"
            data-audio-id="{{ $audioId }}"
            aria-label="Play audio">
        <span class="play-icon pointer-events-none inline-flex items-center justify-center"><i data-lucide="play" class="pointer-events-none ml-0.5 h-3.5 w-3.5 fill-current"></i></span>
        <span class="pause-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><i data-lucide="pause" class="pointer-events-none h-3.5 w-3.5 fill-current"></i></span>
        <span class="loading-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><span class="loading loading-spinner loading-xs"></span></span>
    </button>

    {{-- Current time, track, total time --}}
    <span class="audio-current-time w-7 shrink-0 text-right font-mono text-[10px] tabular-nums text-base-content/60"
          data-audio-id="{{ $audioId }}">0:00</span>

    <div class="group relative flex h-5 min-w-0 flex-1 cursor-pointer touch-none select-none items-center"
         data-audio-progress-track>
        <div class="relative h-0.5 w-full rounded-full bg-base-content/15 transition-[height] duration-150 group-hover:h-1">
            <div class="audio-buffered absolute inset-y-0 left-0 rounded-full bg-base-content/20 w-0"></div>
            <div class="audio-progress absolute inset-y-0 left-0 rounded-full bg-primary transition-[width] duration-150 ease-linear w-0">
                {{-- Dot is always visible so the bar reads as a slider at this thin size --}}
                <span class="absolute right-0 top-1/2 h-2 w-2 -translate-y-1/2 translate-x-1/2 rounded-full bg-primary"></span>
            </div>
        </div>
    </div>

    <span class="audio-total-time hidden w-7 shrink-0 font-mono text-[10px] tabular-nums text-base-content/60 sm:inline"
          data-audio-id="{{ $audioId }}">{{ $totalLabel }}</span>

    {{-- Shared actions (owns the [data-audio-actions] wrapper) --}}
    @include('partials.bleep-media.audio.actions')
</div>
