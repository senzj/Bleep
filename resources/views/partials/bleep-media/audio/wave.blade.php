{{-- Variant: wave — the waveform is the progress bar (SoundCloud-style).
     [play] [waveform / time + actions underneath]

     The bars are decorative: a deterministic pseudo-waveform seeded from the
     media, so the same file always draws the same shape. The coloured copy is
     clipped by .audio-progress (whose width audio.js already sets), and
     100cqw keeps its bars the same width as the track they sit on. --}}
@php
    $barCount = 48;
    $seed     = crc32((string) ($mediaId ?: $src));
    $bars     = [];

    for ($i = 0; $i < $barCount; $i++) {
        $seed = ($seed * 1103515245 + 12345) & 0x7fffffff;
        $rand = ($seed % 1000) / 1000;
        // Taller in the middle, shorter at the ends, so it reads like a waveform.
        $env  = 0.55 + 0.45 * sin(M_PI * ($i + 1) / ($barCount + 1));
        $bars[] = (int) round(16 + 84 * $rand * $env);
    }
@endphp

<div class="flex items-center gap-3">

    {{-- Play / Pause --}}
    <button type="button"
            class="audio-play-btn btn btn-primary btn-circle h-11 min-h-0 w-11 shrink-0 p-0 shadow-sm ring-4 ring-primary/15 transition-transform active:scale-95 touch-manipulation"
            data-audio-id="{{ $audioId }}"
            aria-label="Play audio">
        <span class="play-icon pointer-events-none inline-flex items-center justify-center"><i data-lucide="play" class="pointer-events-none ml-0.5 h-5 w-5 fill-current"></i></span>
        <span class="pause-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><i data-lucide="pause" class="pointer-events-none h-5 w-5 fill-current"></i></span>
        <span class="loading-icon pointer-events-none inline-flex items-center justify-center" style="display:none;"><span class="loading loading-spinner loading-sm"></span></span>
    </button>

    <div class="min-w-0 flex-1">

        {{-- Waveform = progress track --}}
        <div class="relative h-9 w-full cursor-pointer touch-none select-none [container-type:inline-size]"
             data-audio-progress-track>

            {{-- Unplayed bars --}}
            <div class="absolute inset-0 flex items-center gap-[2px]" aria-hidden="true">
                @foreach($bars as $h)
                    <span class="min-w-0 flex-1 rounded-full bg-base-content/20" style="height:{{ $h }}%"></span>
                @endforeach
            </div>

            {{-- Played bars: same shape, clipped to the playback position --}}
            <div class="audio-progress absolute inset-y-0 left-0 overflow-hidden transition-[width] duration-150 ease-linear w-0" aria-hidden="true">
                <div class="flex h-full w-[100cqw] items-center gap-[2px]">
                    @foreach($bars as $h)
                        <span class="min-w-0 flex-1 rounded-full bg-primary" style="height:{{ $h }}%"></span>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Time on the left, actions on the right --}}
        <div class="mt-0.5 flex items-center justify-between gap-2">
            <p class="font-mono text-[11px] tabular-nums text-base-content/60">
                <span class="audio-current-time" data-audio-id="{{ $audioId }}">0:00</span><span class="mx-0.5 opacity-50">/</span><span class="audio-total-time" data-audio-id="{{ $audioId }}">{{ $totalLabel }}</span>
            </p>

            {{-- Shared actions (owns the [data-audio-actions] wrapper) --}}
            @include('partials.bleep-media.audio.actions')
        </div>
    </div>
</div>
