<?php

it('uses settings, media and theme tabs with media sub-filters', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('const tabs = [')
        ->toContain("{ key: 'settings'")
        ->toContain("{ key: 'media'")
        ->toContain("{ key: 'theme'")
        ->not->toContain("{ key: 'search'")
        ->not->toContain("{ key: 'pinned'")
        ->not->toContain("{ key: 'files'")
        ->not->toContain("{ key: 'links'")
        ->not->toContain("{ key: 'group'")
        ->toContain("const mediaFilters = ['images', 'videos', 'files', 'links']");
});

it('opens search from a settings button with voice and date filters', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('grid-cols-3')
        ->toContain('openSearchTab')
        ->toContain("activeTab.value = 'search'")
        ->toContain("const searchType = ref('all')")
        ->toContain("searchType === 'voice'")
        ->toContain('type="date"')
        ->toContain('searchFrom')
        ->toContain('searchTo')
        ->toContain('searchGroups')
        ->toContain('resultMedia')
        ->toContain('formatClock')
        ->toContain('message.sender?.profile_picture_url')
        ->toMatch("/activeTab === 'search'[\\s\\S]*?Search messages[\\s\\S]*?Voice messages[\\s\\S]*?searchGroups/");
});

it('keeps every appearance control in the theme tab', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toMatch("/<section v-else-if=\"activeTab === 'theme'\"[\\s\\S]*?<!-- Appearance -->[\\s\\S]*?Theme presets[\\s\\S]*?Bubble colour/")
        ->toMatch("/<section v-if=\"activeTab === 'settings'\"[\\s\\S]*?<!-- People -->[\\s\\S]*?<!-- Chat toggles -->[\\s\\S]*?<\\/section>/");

    $settingsSection = substr($settings, strpos($settings, "activeTab === 'settings'"));
    $settingsSection = substr($settingsSection, 0, strpos($settingsSection, "activeTab === 'theme'"));

    expect($settingsSection)->not->toContain('Theme presets');
});

it('opens the shared media viewer from gallery tiles and marks the sender', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('data-bleep-media')
        ->toContain('data-media-index')
        ->toContain(':data-media-type="mediaTileType(entry.item)"')
        ->toContain(':data-media-src="mediaTileSrc(entry.item)"')
        ->toContain('openMediaTile')
        ->toContain('entry.message.sender?.profile_picture_url')
        ->toContain("item.media_kind !== 'voice'");
});

it('puts the conversation header actions in the settings surface', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('data-settings-avatar')
        ->toContain('changeConversationAvatar')
        ->toContain('data-settings-search')
        ->toContain('data-settings-add-member')
        ->toContain('data-settings-invite')
        ->toMatch('/<header[\s\S]*?data-settings-avatar[\s\S]*?<\/header>/');
});

it('uses a compact all-in-one media filter dropdown that resets to all', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain("const mediaFilter = ref('all')")
        ->toContain('mediaFilterOptions')
        ->toContain('selectMediaFilter')
        ->toContain('resetMediaFilter')
        ->not->toContain('role="tablist"')
        ->toContain('aria-haspopup="menu"');
});

it('shows video thumbnails and private notes in settings', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));
    $preferences = file_get_contents(resource_path('js/vue/Chat/composables/useChatPreferences.js'));

    expect($settings)
        ->toContain('mediaThumbSrc')
        ->toContain('preload="metadata"')
        ->toContain('data-private-note')
        ->toContain('noteFor(participant)');
    expect($preferences)
        ->toContain('notes: {}')
        ->toContain('setNote')
        ->toContain('noteFor');
});

it('collapses action labels instead of breaking words', function () {
    $css = file_get_contents(resource_path('css/layout/chat.css'));
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($css)
        ->toContain('.responsive-label')
        ->toContain('white-space: nowrap')
        ->toContain('@media (max-width: 420px)')
        ->toContain('.responsive-label { display: none; }');
    expect($settings)->toContain('responsive-label');
});

it('opens pinned messages from a settings button', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->not->toContain("{ key: 'pinned'")
        ->toContain('openPinnedTab')
        ->toContain('Pinned messages')
        ->toContain('loadPinned')
        ->toContain('pinnedResults')
        ->toContain('pinnedType')
        ->toContain('pinnedFrom')
        ->toContain('pinnedTo')
        ->toContain('data-settings-pinned')
        ->toContain('data-pinned-results')
        ->toContain('data-pinned-unpin')
        ->toContain('pinnedRevisionByConversation');
});

it('declares the conversation id before the pinned watcher reads it', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    // The pinnedRevision watch is not lazy: it evaluates the computed during
    // setup, so a later conversationId declaration throws a TDZ error and the
    // whole settings panel fails to render (the menu appeared not to open).
    $conversationIdAt = strpos($settings, 'const conversationId = computed');
    $pinnedWatchAt = strpos($settings, 'watch(pinnedRevision');

    expect($conversationIdAt)->not->toBeFalse();
    expect($pinnedWatchAt)->not->toBeFalse();
    expect($conversationIdAt)->toBeLessThan($pinnedWatchAt);
});

it('keeps pinned and search out of the conversation header', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($message)
        ->toContain('data-chat-header-menu')
        ->not->toContain('openPinnedMessages')
        ->toContain('startMessageSelection')
        ->toContain('handleCancelSelection');

    expect($settings)
        ->toContain('Search messages')
        ->toContain('Pinned messages')
        ->toMatch("/activeTab === 'settings'[\\s\\S]*?Tools[\\s\\S]*?openSearchTab[\\s\\S]*?openPinnedTab/");

    expect(file_get_contents(resource_path('js/vue/Chat/App.vue')))->toContain('settingsInitialTab');
});
