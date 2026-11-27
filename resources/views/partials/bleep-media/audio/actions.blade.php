{{-- Shared actions, IDENTICAL in every variant: speed · volume · download.
     This partial owns the [data-audio-actions] wrapper, so bleepMediaPolicy
     injects its background / off-screen / mini-player controls into the same
     kind of container, with the same spacing, in every layout.

     Styling tokens come from the $ui array in audio.blade.php. --}}
@php
    // One icon per volume level. Rendered statically and toggled with x-show,
    // because swapping data-lucide on an element lucide has already replaced
    // with an <svg> doesn't update it.
    $volumeIcons = [
        'volume-x' => 'isMuted || volume == 0',
        'volume-1' => '!isMuted && volume > 0 && volume <= 50',
        'volume-2' => '!isMuted && volume > 50',
    ];
@endphp

{{-- The [&_…] variants give every .btn / svg inside this wrapper (including
     buttons injected by bleepMediaPolicy) the same 24px box and 16px icon,
     with no separate stylesheet. --}}
<div class="flex shrink-0 items-center {{ $ui['gap'] }}
            [&_.btn]:h-6 [&_.btn]:min-h-0 [&_.btn-circle]:w-6 [&_.btn-square]:w-6
            [&_.btn-circle]:p-0 [&_.btn-square]:p-0 [&_.btn_svg]:h-4 [&_.btn_svg]:w-4 [&_.btn_svg]:shrink-0"
     data-audio-actions>

    {{-- Speed --}}
    <div class="relative" x-data="{ open: false }">
        <button type="button"
                class="audio-speed-btn {{ $ui['speed'] }}"
                data-audio-id="{{ $audioId }}"
                aria-label="Playback speed"
                @click="open = !open">
            <span class="audio-speed-label text-xs font-semibold">1x</span>
        </button>
        <div x-show="open"
             x-cloak
             x-transition
             @click.outside="open = false"
             class="absolute bottom-full right-0 z-50 mb-1 w-20 p-1 {{ $ui['popup'] }}">
            @foreach([0.5, 0.75, 1, 1.25, 1.5, 2] as $speed)
                <button type="button"
                        class="audio-speed-option w-full px-2 py-1 text-left text-xs hover:bg-base-200 {{ $ui['option'] }} {{ $speed == 1 ? 'bg-primary/20 font-semibold' : '' }}"
                        data-speed="{{ $speed }}"
                        @click="open = false">{{ $speed }}x</button>
            @endforeach
        </div>
    </div>

    {{-- Volume: always shown, on every screen size and in every variant.
         Tapping opens a popup with mute + slider. --}}
    <div class="relative"
        x-cloak
        x-data="{
            open: false,
            isMuted: false,
            volume: Math.round((parseFloat(localStorage.getItem('bleepAudioVolume') ?? '1') || 1) * 100),
            init() {
                // audio.js fires bleep:volume-icon whenever the level changes.
                this.$el.addEventListener('bleep:volume-icon', (e) => {
                    this.volume  = e.detail.volumePct;
                    this.isMuted = e.detail.volume === 0;
                });
            }
        }">

        <button type="button"
                data-audio-volume-btn
                class="{{ $ui['icon'] }}"
                @click="open = !open"
                :aria-label="isMuted ? 'Volume (muted)' : 'Volume'"
                aria-haspopup="true">
            @foreach($volumeIcons as $icon => $when)
                <span x-show="{{ $when }}" class="pointer-events-none inline-flex items-center justify-center"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
            @endforeach
        </button>

        <div x-show="open"
             x-transition
             @click.outside="open = false"
             class="absolute bottom-full right-0 z-50 mb-1 flex min-w-[170px] items-center gap-2 px-3 py-2 {{ $ui['popup'] }}">

            <button type="button"
                    class="shrink-0 transition-colors"
                    :class="isMuted ? 'text-error' : 'text-base-content/60 hover:text-base-content'"
                    @click="
                        isMuted = !isMuted;
                        if (isMuted) {
                            $dispatch('audio-volume-change', 0);
                        } else {
                            $dispatch('audio-volume-change', volume || 100);
                        }
                    "
                    :aria-label="isMuted ? 'Unmute' : 'Mute'">
                @foreach($volumeIcons as $icon => $when)
                    <span x-show="{{ $when }}" class="pointer-events-none inline-flex items-center justify-center"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                @endforeach
            </button>

            <input type="range"
                   class="audio-volume-slider range range-xs range-primary flex-1"
                   data-audio-id="{{ $audioId }}"
                   min="0" max="100"
                   x-model="volume"
                   @input="isMuted = (volume == 0); $dispatch('audio-volume-change', volume)"
                   @change="isMuted = (volume == 0); $dispatch('audio-volume-change', volume)" />

            <span class="w-9 text-right text-xs tabular-nums text-base-content/60" x-text="volume + '%'"></span>
        </div>
    </div>

    {{-- Download — only rendered when the viewer has media downloads enabled. --}}
    @if ($allowDownload)
        @php
            $dlHref = $downloadUrl ?: $src;
            $dlName = $downloadName ?: (
                ($base = strtok($dlHref, '?')) && ($parts = explode('/', $base))
                    ? (end($parts) ?: 'audio')
                    : 'audio'
            );
        @endphp
        <a href="{{ $dlHref }}"
           download="{{ $dlName }}"
           data-media-download
           class="{{ $ui['icon'] }} hidden sm:inline-flex"
           title="Download"
           aria-label="Download audio">
            <i data-lucide="download" class="h-4 w-4"></i>
        </a>
    @endif
</div>
