<?php

it('renders a selection bar instead of the composer while selecting', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));
    $bar = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageSelectionBar.vue'));

    expect($message)
        ->toContain('MessageSelectionBar')
        ->toContain('ForwardMessagesModal')
        ->toContain('v-if="!store.state.selectionMode"')
        ->toContain('@delete="deleteSelectedMessages"')
        ->toContain('@forward="openForwardForSelection"')
        ->toContain('handleCancelSelection');

    expect($bar)
        ->not->toContain('Select all')
        ->toContain('data-message-selection-bar')
        ->toContain("\$emit('forward')")
        ->toContain("\$emit('delete')")
        ->toContain('hidden sm:inline');
});

it('forwards a single message without entering selection mode', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));

    preg_match('/const handleForwardMessage = \(message\) => \{.*?\n\};/s', $message, $match);

    expect($match)->not->toBeEmpty()
        ->and($match[0])->toContain('forwardIds.value = [Number(message.id)]')
        ->and($match[0])->toContain('forwardOpen.value = true')
        ->and($match[0])->not->toContain('startMessageSelection');
});

it('clears selection when the forward flow closes or the conversation changes', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));

    expect($message)
        ->toMatch('/const closeForward = \(\) => \{[\s\S]*?forwardOpen\.value = false;[\s\S]*?forwardIds\.value = \[\];[\s\S]*?\};/')
        ->toMatch('/watch\(\(\) => store\.state\.activeConversationId[\s\S]*?clearMessageSelection\(\);[\s\S]*?closeForward\(\);/');
});

it('caps forwarding at twenty three conversations in the picker', function () {
    $modal = file_get_contents(resource_path('js/vue/Chat/components/messages/ForwardMessagesModal.vue'));

    expect($modal)
        ->toContain('MAX_FORWARD_TARGETS = 23')
        ->toContain('selectedIds')
        ->toContain('data-forward-messages')
        ->toContain('disabled');
});

it('toggles selection from the bubble and disables playback gestures', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($bubble)
        ->toContain('selecting')
        ->toContain('selected')
        ->toContain('data-selection-toggle')
        ->toContain('onSelectionClick')
        ->toMatch('/if \(!props\.selecting\)|if \(props\.selecting\)/');
});

it('skips messages the viewer cannot delete during a bulk delete', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));

    expect($message)
        ->toContain('can_delete')
        ->toContain('deleteSelectedMessages')
        ->toContain('skipped');
});
