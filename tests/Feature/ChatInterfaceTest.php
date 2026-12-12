<?php

function chatAsset(string $path): string
{
    return file_get_contents(resource_path('js/vue/Chat/'.$path));
}

it('renders sent, delivered and seen receipt states', function () {
    $seen = chatAsset('components/messages/MessageSeen.vue');

    expect($seen)
        ->toContain('Seen by')
        ->toContain('receiptState')
        ->toContain('check-check')
        ->toContain('delivered_to')
        ->toContain('Delivered')
        ->toContain('deliveredNames')
        ->not->toContain('delivered at');
});

it('never draws a read receipt for the viewer themselves', function () {
    $list = chatAsset('components/messages/MessageList.vue');

    expect($list)
        ->toContain('if (uid === Number(props.currentUserId)) return;')
        ->not->toContain('deliveredAvatarsByMessageId');
});

it('only shows a receipt when the server recorded a read', function () {
    $list = chatAsset('components/messages/MessageList.vue');
    $seen = chatAsset('components/messages/MessageSeen.vue');

    // seen_by is authoritative; a participant timestamp alone used to mark a
    // same-second send as seen before the recipient opened the thread.
    expect($list)
        ->toContain('Array.isArray(message.seen_by)')
        ->toContain('latestReadByUser')
        ->not->toContain('msgTime <= readTimestamp');

    expect($seen)
        ->toContain('check-check')
        ->toContain('showReceipt')
        ->toContain('props.mine && !isSending');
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

it('collapses four or more chat images into one stacked gallery card', function () {
    $media = chatAsset('components/messages/MessageMedia.vue');
    $image = chatAsset('components/media/Image.vue');

    expect($media)
        ->toContain('STACK_THRESHOLD = 4')
        ->toContain('imageItems.value.length >= STACK_THRESHOLD')
        ->toContain('data-bleep-media')
        ->toContain('grouped')
        ->toContain('grid-cols-2')
        ->toContain('origin-bottom')
        ->toContain('-rotate-2')
        ->toContain('attachmentItems')
        // Two and three image galleries use square tiles at a fixed width.
        ->toContain("imageItems.length >= 3 ? 'w-72 max-w-full grid-cols-3' : 'w-60 max-w-full grid-cols-2'")
        ->toContain('aspect-square min-w-0 overflow-hidden rounded-xl')
        ->not->toContain('sm:grid-cols-3');

    expect($image)
        ->toContain('grouped: { type: Boolean, default: false }')
        ->toContain(':data-bleep-media="grouped ? undefined : \'\'"')
        ->toContain('max-h-80')
        ->toContain('max-w-60')
        ->toContain('object-contain');
});

it('renders one shared action bar beside every message type', function () {
    $bubble = chatAsset('components/messages/MessageBubble.vue');
    $actions = chatAsset('components/messages/MessageActions.vue');

    expect($bubble)
        ->toContain('relative flex min-w-0 max-w-full flex-col')
        ->toContain('class="chat-media max-w-[14rem] sm:max-w-[min(100%,28rem)]"')
        ->toContain('One action bar for every message and media type.')
        ->toContain('<MessageMedia :message="message" filter="nonVoice" :mine="mine" />')
        ->not->toContain('relative inline-block max-w-full text-left');

    // The bubble owns a single action bar; every media type reuses it.
    expect(substr_count($bubble, '<MessageActions'))->toBe(1);

    expect($actions)
        ->toContain('gap-0.5')
        ->toContain("mine ? 'right-full mr-1' : 'left-full ml-1'")
        ->toContain('bg-base-content/10');
});

it('focuses the composer when a reply is started', function () {
    $input = chatAsset('components/input/MessageInput.vue');
    $textarea = chatAsset('components/input/TextAreaInput.vue');
    $message = chatAsset('layout/Message.vue');

    expect($textarea)
        ->toContain('defineExpose({ focus })')
        ->toContain('inputRef.value?.focus()');

    expect($input)
        ->toContain('watch(() => store.state.replyToMessage')
        ->toContain('textAreaRef.value?.focus?.()')
        ->toContain("window.addEventListener('chat:focus-composer', focusTextInput)")
        ->toContain('ref="textAreaRef"');

    expect($message)
        ->toContain("window.dispatchEvent(new CustomEvent('chat:focus-composer'))");
});

it('renders typed system messages as centred notices', function () {
    $list = chatAsset('components/messages/MessageList.vue');
    $bubble = chatAsset('components/messages/MessageBubble.vue');

    expect($list)->toContain("message.type === 'system'");
    expect($bubble)
        ->toContain("case 'theme.personal'")
        ->toContain("case 'theme.shared'")
        ->toContain("case 'conversation.avatar'")
        ->toContain('changed their chat theme')
        ->toContain('applied a new chat theme');
});

it('reuses the app video controls and media policy in chat', function () {
    $video = chatAsset('components/media/Video.vue');

    expect($video)
        ->toContain("from '../../../../bleep/posts/media/video/controls/index.js'")
        ->toContain("import '../../../../bleep/posts/media/visibility.js'")
        ->toContain('attachCustomVideoControls(video)')
        ->toContain('window.bleepMediaPolicy?.attachPlayerControls(video)');
});

it('renders the transcript instead of crashing on the current user id', function () {
    $list = chatAsset('components/messages/MessageList.vue');

    // The component script reaches the reader id through props. A bare
    // currentUserId threw during render and left the whole list stuck on
    // "Fetching messages".
    expect($list)
        ->toContain('Number(props.currentUserId)')
        ->toContain('const latestMessageIds')
        ->toContain('showErrorState')
        ->toContain("emit('retry')");
});

it('surfaces a retry when the message fetch fails', function () {
    $store = chatAsset('store/useMessageStore.js');
    $layout = chatAsset('layout/Message.vue');

    expect($store)
        ->toContain('meta.error = null')
        ->toContain('meta.error = error?.response?.data?.message')
        ->and($layout)
        ->toContain(':error="activeConversationMeta.error || \'\'"')
        ->toContain('@retry="handleRetryMessages"');
});

it('sends a caption and its attachments as separate messages', function () {
    $input = chatAsset('components/input/MessageInput.vue');

    expect($input)
        ->toContain('await store.sendMessage({ body, reply_to_id: replyId });')
        ->toContain('body: null,')
        ->toContain('reply_to_id: body ? null : replyId,');
});

it('pages a grouped chat gallery with a horizontal swipe', function () {
    $modal = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));

    expect($modal)
        ->toContain("element.closest('[data-bleep-media]') === bleepMedia")
        ->toContain('Math.abs(deltaX) > 60')
        ->toContain('nextBtn.click()');
});

it('offers a video download only when media downloads are enabled', function () {
    $video = chatAsset('components/media/Video.vue');
    $control = file_get_contents(resource_path('js/bleep/posts/media/video/controls/download.js'));

    expect($video)
        ->toContain('data-media-download')
        ->toContain('downloadsEnabled')
        ->toContain("key !== 'media_downloads'");

    expect($control)
        ->toContain("document.body.dataset.mediaDownloads === '1'")
        ->toContain('data-media-download');
});

it('sends voice and date filters to the conversation search endpoint', function () {
    $store = chatAsset('store/useMessageStore.js');

    expect($store)
        ->toContain('const searchConversation = async (conversationId, { term = \'\', type = \'all\', from = \'\', to = \'\' } = {})')
        ->toContain('params: { q: term, type, from, to }');
});

it('loads the page around a search hit before jumping to it', function () {
    $store = chatAsset('store/useMessageStore.js');
    $list = chatAsset('components/messages/MessageList.vue');
    $layout = chatAsset('layout/Message.vue');

    expect($store)
        ->toContain('const fetchMessageContext = async (conversationId, messageId)')
        ->toContain('before_id: Number(messageId) + 1')
        ->toContain('fetchMessageContext,');

    expect($list)
        ->toContain('store.fetchMessageContext(props.conversationId, pendingJumpId)')
        ->toContain('conversationId: {');

    expect($layout)->toContain(':conversation-id="store.state.activeConversationId"');
});
