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
    $helper = file_get_contents(resource_path('js/utils/clipboard.js'));

    expect($clipboard)
        ->toContain('[Voice message]')
        ->toContain('[Image]')
        ->toContain('[Video]')
        ->toContain('[Audio]')
        ->toContain('[File]')
        ->toContain('[Shared bleep]')
        ->toContain('import { copyTextToClipboard }')
        ->toContain('return copyTextToClipboard(text)')
        ->not->toContain('await navigator.clipboard.writeText')
        ->toContain('messageClipboardText');

    expect($helper)
        ->toContain('navigator.clipboard.writeText')
        ->toContain("document.execCommand('copy')")
        ->toContain('legacyCopyText')
        ->toContain('window.isSecureContext')
        ->toContain('selection.addRange(previousRange)');
});

it('copies chat messages and share links inside the click gesture', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $share = file_get_contents(resource_path('js/bleep/posts/share.js'));
    $helper = file_get_contents(resource_path('js/utils/clipboard.js'));

    expect($bubble)
        ->not->toContain('const handleCopy = async')
        ->toMatch('/const handleCopy = \(\) => \{[\s\S]*?const pending = copyMessageText\(props\.message\);[\s\S]*?closeActionMenu\(\);[\s\S]*?pending\.then/');

    expect($share)
        ->not->toContain('const copyHandler = async')
        ->toContain('copyToClipboard(shareUrl || input.value')
        ->toContain('ensureShareUrl().catch')
        ->toMatch('/const copyHandler = \(\) => \{[\s\S]*?copyToClipboard\([\s\S]*?ensureShareUrl\(\)\.catch/');

    expect($helper)
        ->toMatch('/export function copyTextToClipboard\(text\) \{[\s\S]*?window\.isSecureContext && navigator\?\.clipboard\?\.writeText[\s\S]*?const write = navigator\.clipboard\.writeText\(text\);/');
});
