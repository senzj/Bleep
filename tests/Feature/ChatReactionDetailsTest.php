<?php

it('opens the reaction list instead of toggling when a pill is clicked', function () {
    $footer = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageFooter.vue'));

    expect($footer)
        ->toContain("emit('open-details', group.emoji)")
        ->not->toContain('store.toggleReaction');
});

it('groups every reaction under one pill with a shared count', function () {
    $footer = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageFooter.vue'));

    expect($footer)
        ->toContain('groups[r.emoji].count++')
        ->toContain('v-for="group in groupedReactions"')
        ->toContain('{{ group.count }}');
});

it('lists who reacted, quotes the message and removes only your own reaction', function () {
    $modal = file_get_contents(resource_path('js/vue/Chat/components/messages/ReactionDetailsModal.vue'));

    expect($modal)
        ->toContain("{{ senderName }}'s message")
        ->toContain('data-reaction-details')
        ->toContain('reactor.isMine')
        ->toContain('Remove')
        ->toContain("emit('remove', reactor.emoji)")
        ->toContain('Close')
        ->toContain('/images/avatar/default.jpg');
});

it('feeds reaction pills into the details modal', function () {
    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));

    expect($bubble)
        ->toContain("import ReactionDetailsModal from './ReactionDetailsModal.vue'")
        ->toContain('<ReactionDetailsModal')
        ->toContain('@open-details="openReactionDetails"')
        ->toContain('@remove="removeReaction"')
        ->toContain('store.toggleReaction(props.message.id, emoji)');
});

it('offers a keyboard-sized emoji set instead of nine fixed reactions', function () {
    $options = file_get_contents(resource_path('js/vue/components/reactionOptions.js'));

    expect(substr_count($options, "emoji: '"))->toBeGreaterThanOrEqual(60);

    foreach (['🤣', '🙌', '🫡', '🥳', '👀', '💜', '🍕', '🎉'] as $emoji) {
        expect($options)->toContain($emoji);
    }
});
