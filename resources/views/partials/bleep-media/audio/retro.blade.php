{{-- Variant: retro — hard-edged window chrome, LCD readout, segmented progress bar.
     Colours all come from DaisyUI theme tokens, so it follows the active theme. --}}

{{-- Title bar --}}
<div class="flex items-center justify-between gap-2 bg-base-content px-2 py-0.5 text-[10px] uppercase tracking-wider text-base-100">
    <span class="min-w-0 truncate">▶ {{ $title }}@if($subtitle) · {{ $subtitle }}@endif</span>
    <span class="shrink-0 opacity-70">♪ audio</span>
</div>

<div class="flex items-center gap-2 p-2">

    {{-- Play / Pause: square button with a hard shadow that "presses" in --}}
    <button type="button"
            class="audio-play-btn btn btn-primary h-10 min-h-0 w-10 shrink-0 rounded-none border-2 border-base-content p-0 shadow-[2px_2px_0_0_currentColor] transition-transform active:translate-x-0.5 active:translate-y-0.5 active:shadow-none touch-manipulation"
            data-audio-id="{{ $audioId }}"
            aria-label="Play audio">
        <span class="play-icon pointer-events-none inline-flex items-center justify-center"><i data-lucide="play" class="pointer-events-none ml-0.5 h-4 w-4 fill-current"></i></span>
        <span class="pause-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><i data-lucide="pause" class="pointer-events-none h-4 w-4 fill-current"></i></span>
        <span class="loading-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><span class="loading loading-spinner loading-xs"></span></span>
    </button>

    <div class="min-w-0 flex-1">
        <div class="mb-1 flex items-center justify-between gap-2">

            {{-- LCD readout --}}
            <div class="min-w-0 border-2 border-base-content bg-neutral px-2 py-0.5 leading-none text-neutral-content shadow-[inset_1px_1px_0_0_rgba(0,0,0,0.5)]">
                <span class="audio-current-time text-base font-bold tabular-nums tracking-widest" data-audio-id="{{ $audioId }}">0:00</span>
                <span class="ml-1 text-[10px] opacity-60">/ <span class="audio-total-time" data-audio-id="{{ $audioId }}">{{ $totalLabel }}</span></span>
            </div>

            {{-- Shared actions (owns the [data-audio-actions] wrapper) --}}
            @include('partials.bleep-media.audio.actions')
        </div>

        {{-- Segmented progress bar: a repeating mask cuts the fill into blocks. --}}
        <div class="group relative flex h-5 cursor-pointer touch-none select-none items-center"
             data-audio-progress-track>
            <div class="relative h-3 w-full border-2 border-base-content bg-base-100">
                <div class="audio-buffered absolute inset-y-0 left-0 bg-base-content/15 w-0"></div>
                <div class="audio-progress absolute inset-y-0 left-0 w-0 bg-primary
                            [-webkit-mask-image:repeating-linear-gradient(90deg,#000_0_5px,transparent_5px_7px)]
                            [mask-image:repeating-linear-gradient(90deg,#000_0_5px,transparent_5px_7px)]"></div>
            </div>
        </div>
    </div>
</div>
