<?php

function chatAsset(string $path): string
{
    return file_get_contents(resource_path('js/vue/Chat/'.$path));
}

it('renders read receipts only, with a relative seen label', function () {
    $seen = chatAsset('components/messages/MessageSeen.vue');

    expect($seen)
        ->toContain('Seen')
        ->toContain('relativeAgo')
        ->not->toContain('deliveredAvatars')
        ->not->toContain('Delivered to')
        ->not->toContain('delivered at');
});

it('never draws a read receipt for the viewer themselves', function () {
    $list = chatAsset('components/messages/MessageList.vue');

    expect($list)
        ->toContain('if (uid === Number(props.currentUserId)) return;')
        ->not->toContain('deliveredAvatarsByMessageId');
});

it('does not mark a conversation read while the transcript is hidden', function () {
    $store = chatAsset('store/useMessageStore.js');

    expect($store)
        ->toContain('const transcriptIsVisible')
        ->toContain("document.body?.dataset?.chatView === 'chat'");
});

it('shows an unread count badge in the conversation list', function () {
    $nav = chatAsset('layout/Nav.vue');

    expect($nav)
        ->toContain('bg-red-500')
        ->toContain('unread_count > 99')
        ->toContain('unread messages');
});

it('merges nicknames, chat preferences and appearance into one settings panel', function () {
    $settings = chatAsset('components/settings/ChatSettings.vue');

    expect($settings)
        ->toContain("key: 'settings'")
        ->not->toContain("key: 'nicknames'")
        ->not->toContain("key: 'appearance'")
        ->toContain('Nicknames')
        ->toContain('Theme presets');

    // Nicknames are rendered before the appearance controls.
    expect(strpos($settings, '>Nicknames<'))->toBeLessThan(strpos($settings, '>Chat background<'));
});

it('groups the shared media timeline by day', function () {
    $settings = chatAsset('components/settings/ChatSettings.vue');

    expect($settings)
        ->toContain('mediaEntriesByDate')
        ->toContain('fileEntriesByDate')
        ->toContain('jumpToMessage');
});

it('carries a settings jump into the transcript', function () {
    $jump = chatAsset('composables/useMessageJump.js');
    $app = chatAsset('App.vue');

    expect($jump)->toContain('requestMessageJump')->toContain('consumeMessageJump');
    expect($app)->toContain('@jump-to-message="onJumpToMessage"');
});
