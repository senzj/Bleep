<?php

it('shows the receipt on every sender\'s latest message', function () {
    $list = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageList.vue'));

    expect($list)
        ->toContain('const latestMessageIds = computed')
        ->toContain('latestMessageIds.has(Number(message.id))')
        ->not->toContain('latestOwnMessageId');
});

it('overlays reactions on the bubble and keeps the receipt below the clock', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    $anchorAt = strpos($bubble, 'chat-message-anchor');
    $reactionsAt = strpos($bubble, '<MessageFooter');
    $seenAt = strpos($bubble, '<MessageSeen');
    $clockAt = strpos($bubble, 'class="chat-footer');

    expect($anchorAt)->not->toBeFalse();
    expect($reactionsAt)->not->toBeFalse();
    expect($seenAt)->not->toBeFalse();
    expect($clockAt)->not->toBeFalse();

    // Reactions sit in the anchored bubble block, then the clock, then the
    // receipt.
    expect($reactionsAt)->toBeGreaterThan($anchorAt);
    expect($clockAt)->toBeGreaterThan($reactionsAt);
    expect($seenAt)->toBeGreaterThan($clockAt);

    // Absolute positioning keeps reactions from adding a row that shifts the
    // bubble upward. Voice notes use their end edge; text leans away.
    expect($bubble)
        ->toContain('absolute inset-x-0 bottom-0 z-20 flex translate-y-3/4')
        ->toContain(':class="hasVoice ? \'justify-end pr-1\' : (mine ? \'justify-start\' : \'justify-end\')"')
        ->toContain('class="chat-footer flex w-full flex-wrap items-center gap-2"')
        ->toContain("hasVoice ? 'mt-5' : 'mt-1'");
});

it('paints the active reaction with flat colours instead of a tint', function () {
    $footer = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageFooter.vue'));

    expect($footer)
        ->toContain('border-primary bg-primary text-primary-content')
        ->not->toContain('bg-primary/10');
});

it('uses the server reader list for the exact message', function () {
    $seen = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageSeen.vue'));

    // A reader who went on to read a newer message must still count here.
    expect($seen)
        ->toContain('const fromMessage = Array.isArray(props.message?.seen_by)')
        ->toContain('const source = fromMessage.length ? fromMessage : props.seenAvatars');
});

it('lists readers by name and only compacts after eight people', function () {
    $seen = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageSeen.vue'));

    expect($seen)
        ->toContain('const MAX_NAMES = 8')
        ->toContain('hiddenViewerCount')
        ->toContain('Seen by {{ readerNames }}')
        ->toContain('receiptTitle')
        ->not->toContain('MAX_AVATARS');
});

it('keeps chat membership strict in the model and broadcast channels', function () {
    $conversation = file_get_contents(app_path('Models/Conversation.php'));
    $channels = file_get_contents(base_path('routes/channels.php'));

    expect($conversation)
        ->toContain('public function hasAccessFor')
        ->toContain('public function directParticipantIds')
        ->toContain("wherePivotNull('left_at')");

    expect($channels)
        ->toContain('hasAccessFor')
        ->not->toContain("whereHas('participants'");
});
