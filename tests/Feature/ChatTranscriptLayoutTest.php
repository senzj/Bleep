<?php

it('keeps own message bubbles flush with the transcript edge', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $css = file_get_contents(resource_path('css/app.css'));

    // The bubble column fills the row so short bubbles size to their text.
    expect($bubble)
        ->toContain('flex w-full min-w-0 flex-col gap-1')
        ->not->toContain('min-w-30');

    // Own messages carry no avatar, so daisyUI's reserved avatar column must
    // not push the bubble away from the right edge.
    $chatCss = file_get_contents(resource_path('css/layout/chat.css'));

    expect($css)->toContain("@import './layout/chat.css';");

    expect($chatCss)
        ->toContain('.chat-end {')
        ->toContain('grid-template-columns: 1fr;')
        ->toContain('.chat-end .chat-image {');
});

it('anchors the transcript at the newest message', function () {
    $list = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageList.vue'));

    expect($list)
        ->toContain('const initialScroll')
        ->toContain('scrollToBottom')
        ->toContain('showInitialLoader')
        ->toContain('Loading older messages')
        ->toContain('Jump to latest messages');
});
