<?php

it('anchors actions to the message content instead of the full row', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($bubble)
        ->toContain('chat-message-anchor')
        ->toContain("hasVoice ? 'w-[min(20rem,100%)]' : 'w-fit'")
        ->toMatch('/MessageReply[\s\S]*?chat-message-anchor[\s\S]*?MessageActions/')
        ->not->toContain("hasVoice ? 'w-full'");
});

it('offers copy, forward, pin and select on every message type', function () {
    $actions = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageActions.vue'));
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($actions)
        ->toContain("emit('copy')")
        ->toContain("emit('forward')")
        ->toContain("emit('toggle-pin')")
        ->toContain("emit('select')")
        ->toContain('Copy')
        ->toContain('Forward')
        ->toContain('Pin')
        ->toContain('Unpin')
        ->toContain('Select messages');

    expect($bubble)
        ->toContain('handleCopy')
        ->toContain('handleForward')
        ->toContain('handleTogglePin')
        ->toContain('handleSelect')
        ->toContain('data-message-pinned')
        ->toContain('data-message-forwarded')
        ->toContain('Forwarded');
});

it('adds the same actions to the mobile long-press menu', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($bubble)
        ->toContain('handleCopy')
        ->toContain('handleForward')
        ->toContain('handleTogglePin')
        ->toContain('handleSelect')
        ->toMatch('/mobile long-press menu|showActionMenu[\s\S]*?Copy[\s\S]*?Forward[\s\S]*?Pin/');
});

it('builds a readable clipboard summary for every message shape', function () {
    $clipboard = file_get_contents(resource_path('js/vue/Chat/composables/messageClipboard.js'));

    expect($clipboard)
        ->toContain('[Voice message]')
        ->toContain('[Image]')
        ->toContain('[Video]')
        ->toContain('[Audio]')
        ->toContain('[File]')
        ->toContain('[Shared bleep]')
        ->toContain('navigator.clipboard.writeText')
        ->toContain('document.execCommand')
        ->toContain('messageClipboardText');
});
