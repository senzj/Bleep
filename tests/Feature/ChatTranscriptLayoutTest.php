<?php

it('keeps own message bubbles flush with the transcript edge', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $css = file_get_contents(resource_path('css/app.css'));

    // The bubble column fills the row so short bubbles size to their text.
    expect($bubble)
        ->toContain('flex w-full min-w-0')
        ->toContain('relative flex min-w-0 max-w-full flex-col')
        ->toContain("showsBubble && hasAttachments ? 'gap-3' : 'gap-1'")
        ->not->toContain('min-w-30');

    // Both sides keep their avatar column, so own messages still line up with
    // the right edge without hiding the viewer's picture.
    $chatCss = file_get_contents(resource_path('css/layout/chat.css'));

    expect($css)->toContain("@import './layout/chat.css';");

    expect($chatCss)
        ->toContain('.chat-end .chat-image {')
        ->not->toContain('grid-template-columns: 1fr;')
        ->not->toContain('.chat-end .chat-image {\n    display: none;');
});

it('renders avatars as rounded squares beside every sender', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($bubble)
        ->toContain('chat-image avatar')
        ->toContain('h-10 w-10 overflow-hidden rounded-xl')
        ->toContain('class="h-full w-full object-cover"');
});

it('scopes sticky date headers to their own day group', function () {
    $list = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageList.vue'));

    expect($list)
        ->toContain('class="chat-date-group"')
        ->toContain(':data-date-group="group.key"')
        ->toMatch('/class="chat-date-group"[\s\S]*?sticky top-0[\s\S]*?MessageBubble/');
});

it('keeps long message bodies inside the bubble without clipping', function () {
    $css = file_get_contents(resource_path('css/layout/chat.css'));

    // daisyUI's 1fr track has an automatic min-content floor, so a long
    // unbroken body can widen the grid past the pane. minmax(0, 1fr) removes
    // that floor; the body itself wraps anywhere.
    expect($css)
        ->toContain('grid-template-columns: auto minmax(0, 1fr);')
        ->toContain('grid-template-columns: minmax(0, 1fr) auto;')
        ->toMatch('/\.chat \.chat-bubble > \* \{[^}]*min-width: 0;[^}]*max-width: 100%;/s')
        ->toMatch('/\.chat \.chat-bubble \{[^}]*overflow-wrap: anywhere;/s');

    // Clipping the bubble is explicitly not the fix.
    expect($css)->not->toMatch('/\.chat \.chat-bubble \{[^}]*overflow:\s*hidden/s');
});

it('pins the clock to the trailing edge after the seen receipt', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $footer = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageFooter.vue'));

    // Reactions sit under the bubble, then the clock, and the seen receipt
    // trails the newest message in the thread.
    expect($footer)->not->toContain('<time');

    $reactionsAt = strpos($bubble, '<MessageFooter');
    $clockAt = strpos($bubble, 'class="chat-footer');
    $seenAt = strpos($bubble, '<MessageSeen');

    expect($bubble)->toContain("mine ? 'justify-end' : 'justify-start'");
    expect($reactionsAt)->not->toBeFalse();
    expect($clockAt)->not->toBeFalse();
    expect($seenAt)->not->toBeFalse();
    expect($reactionsAt)->toBeLessThan($clockAt);
    expect($clockAt)->toBeLessThan($seenAt);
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
