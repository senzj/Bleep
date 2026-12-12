<?php

it('narrows chat media on phones so ownership is obvious', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $video = file_get_contents(resource_path('js/vue/Chat/components/media/Video.vue'));
    $css = file_get_contents(resource_path('css/layout/chat.css'));

    expect($bubble)
        ->toContain('max-w-[14rem]')
        ->toContain('sm:max-w-[min(100%,28rem)]');
    expect($video)->toContain('max-w-[12rem]')->toContain('sm:max-w-[28rem]');
    expect($css)->toContain('.chat-media');
});

it('shows sender, date and seconds in the stacked gallery header', function () {
    $media = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageMedia.vue'));

    expect($media)
        ->toContain('useChatPreferences')
        ->toContain('displayName(message.sender')
        ->toContain('sheetTimestamp')
        ->toContain('second:')
        ->toContain('data-gallery-header')
        ->toContain('data-gallery-card')
        ->toContain('grid grid-cols-2 gap-2');
});

it('shows a pointer cursor on stacked images and video play buttons', function () {
    $media = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageMedia.vue'));
    $video = file_get_contents(resource_path('js/vue/Chat/components/media/Video.vue'));

    expect($media)->toContain('cursor-pointer');
    expect($video)->toContain('cursor-pointer');
});

it('expands the chat stack before opening the sheet', function () {
    $media = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageMedia.vue'));

    expect($media)
        ->toContain('const expanding = ref(false)')
        ->toContain('const openStack =')
        ->toContain('is-expanded')
        ->toContain('data-gallery-stack')
        ->toContain('@click="openStack"')
        ->toContain('prefers-reduced-motion: reduce');
});

it('uses a separate sheet transition for non-stacked galleries', function () {
    $media = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageMedia.vue'));

    expect($media)
        ->toContain('<Transition name="gallery-sheet">')
        ->toContain('.gallery-sheet-enter-active')
        ->toContain('.gallery-sheet-enter-from')
        ->toContain('scale(0.96)');
});
