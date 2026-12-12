@once
    @push('scripts')
        @vite([
            'resources/js/bleep/posts/media/video.js',
            'resources/js/bleep/posts/media/visibility.js',
            'resources/js/bleep/posts/media/gallery-stack.js',
        ])
    @endpush
@endonce

@props([
    'mediaItems',
    'isNsfw' => false,
    'bleep',
    'count' => null,
    'miniTitle' => null,
    'miniSubtitle' => null,
    'posterName' => null,
    'posterHandle' => null,
    'posterAvatar' => null,
])

@php
    $count = $count ?? $mediaItems->count();
    // Single media: border hugs the content. Multi-media: grid fills the width.
    $widthClass = $count === 1 ? 'media-single mx-auto w-fit max-w-full' : 'w-full';

    // Galleries that contain video stack one tile per row on phones. Two videos
    // side by side leave no room for the custom player controls, so the stack
    // keeps every control reachable. Image-only galleries stay compact.
    $hasVideo = $mediaItems->contains(fn ($item) => ($item->type ?? null) === 'video');
    $stacked = $hasVideo && $count > 1;

    $cellClass = $stacked ? 'h-64 sm:h-full' : '';
    $tileObjectClass = $stacked ? 'h-full w-full object-contain' : 'h-full w-full object-cover';
    $twoColumns = $stacked ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-2';
    $gridHeight = $stacked ? 'sm:h-72' : 'h-72';

    // Image-only galleries of 4+ become a fanned deck; 1-3 morph the tile into
    // the viewer. Galleries with video keep the grid so players stay inline.
    $imageOnly = ! $hasVideo;
    $showStack = $imageOnly && $count >= 4;
    $morphGallery = $imageOnly && $count <= 3;
@endphp

<div class="mt-0.5 {{ $widthClass }} overflow-hidden rounded-xl border border-base-300 {{ $isNsfw ? 'nsfw-media-container' : 'bleep-media-gallery' }}" data-bleep-media
    @if($morphGallery) data-gallery-morph @endif
    @if($miniTitle) data-media-title="{{ $miniTitle }}" @endif
    @if($miniSubtitle) data-media-subtitle="{{ $miniSubtitle }}" @endif
    @if($posterName) data-media-poster="{{ $posterName }}" @endif
    @if($posterHandle) data-media-poster-handle="{{ $posterHandle }}" @endif
    @if($posterAvatar) data-media-poster-avatar="{{ $posterAvatar }}" @endif
>
    @if ($count === 1)
        <div class="flex items-center justify-center">
            <x-media.tile
                :media="$mediaItems->first()"
                :index="0"
                :isNsfw="$isNsfw"
                object-class="h-full w-full max-h-72 min-h-48 object-cover"
                video-class="block h-auto w-auto max-h-72 max-w-full object-contain"
                :wrap-video="false"
                class="min-h-48"
            />
        </div>
    @elseif($count === 2)
        {{-- Two: side by side on wider screens, stacked on phones when a video
             needs the full width for its control bar. --}}
        <div class="grid gap-1 bg-base-200 {{ $gridHeight }} {{ $twoColumns }}">
            @foreach($mediaItems as $index => $media)
                <div class="flex items-center justify-center overflow-hidden {{ $cellClass }}">
                    <x-media.tile
                        :media="$media"
                        :index="$index"
                        :isNsfw="$isNsfw"
                        :object-class="$tileObjectClass"
                        class="h-full w-full"
                    />
                </div>
            @endforeach
        </div>
    @elseif($count === 3)
        {{-- Three: one tall tile beside two short tiles on desktop. On phones a
             video gallery stacks all three so each player is usable. --}}
        <div class="grid gap-1 bg-base-200 {{ $gridHeight }} {{ $twoColumns }} {{ $stacked ? 'sm:grid-rows-2' : 'grid-rows-2' }}">
            @foreach($mediaItems as $index => $media)
                <div class="{{ $index === 0
                    ? ($stacked ? 'sm:col-span-1 sm:row-span-2' : 'col-span-1 row-span-2')
                    : ($stacked ? 'sm:col-span-1 sm:row-span-1' : 'col-span-1 row-span-1') }} overflow-hidden {{ $cellClass }}">
                    <x-media.tile
                        :media="$media"
                        :index="$index"
                        :isNsfw="$isNsfw"
                        :object-class="$tileObjectClass"
                        class="h-full w-full"
                    />
                </div>
            @endforeach
        </div>
    @elseif ($showStack)
        <div class="media-stack" data-gallery-stack>
            <div class="media-stack__deck">
                @foreach ($mediaItems->take(3) as $index => $media)
                    <div @class([
                        'media-stack__card',
                        'media-stack__card--back' => $index === 2,
                        'media-stack__card--middle' => $index === 1,
                        'media-stack__card--front' => $index === 0,
                    ]) @if($index === 0) data-gallery-stack-front @endif>
                        <x-media.tile
                            :media="$media"
                            :index="$index"
                            :isNsfw="$isNsfw"
                            object-class="h-full w-full object-cover"
                            video-class="h-full w-full object-cover"
                            class="h-full w-full"
                        />
                    </div>
                @endforeach

                <span class="media-stack__count" aria-hidden="true">
                    {{ $count }} images
                </span>
            </div>

            {{-- Extra images stay in the DOM so the viewer can page past the deck. --}}
            @foreach($mediaItems as $index => $media)
                @if ($index >= 3)
                    <div class="hidden" aria-hidden="true">
                        <x-media.tile
                            :media="$media"
                            :index="$index"
                            :isNsfw="$isNsfw"
                        />
                    </div>
                @endif
            @endforeach
        </div>
    @else
        <div class="grid gap-1 bg-base-200 {{ $gridHeight }} {{ $twoColumns }}">
            @foreach($mediaItems as $index => $media)
                @if ($index >= 4)
                    {{-- Extra items stay in the DOM (hidden) so the viewer can page through all of them. --}}
                    <div class="hidden" aria-hidden="true">
                        <x-media.tile
                            :media="$media"
                            :index="$index"
                            :isNsfw="$isNsfw"
                        />
                    </div>
                @else
                    <div class="relative {{ $stacked ? 'h-64 sm:h-full' : 'h-full min-h-0' }} overflow-hidden">
                        <x-media.tile
                            :media="$media"
                            :index="$index"
                            :isNsfw="$isNsfw"
                            :object-class="$tileObjectClass"
                            video-class="{{ $stacked ? 'h-full w-full object-contain' : 'h-full w-full object-cover' }}"
                            class="h-full w-full"
                        />

                        @if ($index === 3 && $count > 4)
                            <div data-media-overflow class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center bg-black/55 text-2xl font-bold text-white" aria-hidden="true">
                                +{{ $count - 3 }}
                            </div>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>
    @endif
</div>
