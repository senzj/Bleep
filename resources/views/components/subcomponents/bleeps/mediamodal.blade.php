{{-- Media Viewer Modal --}}
<div
    id="media-modal"
    class="m-0! hidden fixed inset-0 z-100 items-center justify-center bg-black/95 media-modal"
    role="dialog"
    aria-modal="true"
    aria-label="Media viewer"
>
    {{-- Top controls --}}
    <div class="absolute top-4 right-4 z-50 flex items-center gap-2">
        {{-- Download (only when the user enabled media downloads) --}}
        <a id="media-modal-download"
           href="#"
           download
           data-media-download
           class="btn btn-circle btn-ghost btn-sm text-white hover:bg-white/10 hidden"
           title="Download media"
           aria-label="Download media">
            <i data-lucide="download" class="w-4 h-4"></i>
        </a>

        {{-- Zoom controls --}}
        <div id="media-modal-zoom-controls" class="flex items-center gap-1 bg-black/50 rounded-full px-2 py-1">
            <button id="media-modal-zoom-out" type="button" aria-label="Zoom out" class="btn btn-circle btn-ghost btn-sm text-white hover:bg-white/10">
                <i data-lucide="zoom-out" class="w-4 h-4"></i>
            </button>
            <span id="media-modal-zoom-level" class="text-white text-xs px-2">100%</span>
            <button id="media-modal-zoom-in" type="button" aria-label="Zoom in" class="btn btn-circle btn-ghost btn-sm text-white hover:bg-white/10">
                <i data-lucide="zoom-in" class="w-4 h-4"></i>
            </button>
            <button id="media-modal-zoom-reset" type="button" aria-label="Reset zoom" class="btn btn-circle btn-ghost btn-sm text-white hover:bg-white/10" title="Reset zoom">
                <i data-lucide="maximize-2" class="w-4 h-4"></i>
            </button>
        </div>

        {{-- Fullscreen (videos only). Kept in the top bar because the custom
             video bar can be out of reach on a small screen. --}}
        <button id="media-modal-fullscreen" type="button" aria-label="Toggle fullscreen"
                class="hidden btn btn-circle btn-ghost bg-transparent! text-white hover:bg-white/10! border-0!">
            <i data-lucide="maximize" class="w-5 h-5"></i>
        </button>

        {{-- Close button --}}
        <button id="media-modal-close" type="button" aria-label="Close media viewer" class="btn btn-circle btn-ghost bg-transparent! text-white hover:bg-white/10! border-0!">
            <i data-lucide="x" class="w-6 h-6"></i>
        </button>
    </div>

    {{-- Navigation buttons --}}
    <button id="media-modal-prev" type="button" aria-label="Previous media" class="hidden absolute left-3 top-1/2 -translate-y-1/2 z-50 btn btn-circle btn-ghost text-white bg-base-300/50 hover:bg-white/10">
        <i data-lucide="chevron-left" class="w-6 h-6"></i>
    </button>

    <button id="media-modal-next" type="button" aria-label="Next media" class="hidden absolute right-3 top-1/2 -translate-y-1/2 z-50 btn btn-circle btn-ghost text-white bg-base-300/50 hover:bg-white/10">
        <i data-lucide="chevron-right" class="w-6 h-6"></i>
    </button>

    {{-- Loader: shown only when an uncached image takes a moment to load. --}}
    <span id="media-modal-loader"
          class="hidden loading loading-spinner loading-lg text-white absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 pointer-events-none"
          aria-hidden="true"></span>

    {{-- Media container --}}
    <div id="media-modal-container" class="flex items-center justify-center max-w-5xl max-h-[90vh] w-full select-none touch-none px-8">
        {{-- Image --}}
        <img id="media-modal-image"
             alt=""
             decoding="async"
             fetchpriority="high"
             class="hidden w-auto h-auto max-w-[95vw] max-h-[85vh] object-contain"
             draggable="false"
             style="transform-origin: center center; width: auto !important; height: auto !important; max-width: 95vw !important; max-height: 85vh !important; object-fit: contain !important;">

        {{-- Video: the viewer drives playback and state, so the feed autoplay
             observer must leave it alone. The stage gives the custom control
             bar a positioned parent inside the centred viewer. --}}
        <div id="media-modal-video-stage" class="relative max-w-[95vw] max-h-[85vh]">
            <video id="media-modal-video"
                   data-no-autoplay
                   class="hidden w-auto h-auto max-w-[95vw] max-h-[85vh] object-contain"
                   controls
                   playsinline
                   style="width: auto !important; height: auto !important; max-width: 95vw !important; max-height: 85vh !important; object-fit: contain !important;">
            </video>
        </div>
    </div>

    {{-- Counter and slide indicator --}}
    <div class="absolute bottom-3 left-1/2 -translate-x-1/2 flex flex-col items-center gap-2">
        <div id="media-modal-dots" class="flex items-center gap-1.5" aria-hidden="true"></div>

        <div class="text-white text-sm bg-black/50 px-4 py-2 rounded-full" aria-live="polite">
            <span id="media-modal-counter">1 / 4</span>
        </div>
    </div>
</div>
