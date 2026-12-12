<?php

it('resolves a shared theme only when the member has not opted out', function () {
    $prefs = file_get_contents(resource_path('js/vue/Chat/composables/useChatPreferences.js'));

    expect($prefs)
        ->toContain('activeThemeFor')
        ->toContain('conversation?.shared_theme')
        ->toContain('theme_opt_out')
        ->toContain('themePreview');
});

it('paints the active or preview theme on the chat surface', function () {
    $message = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));

    expect($message)
        ->toContain(':style="chatSurfaceStyle"')
        ->toContain('data-chat-bg')
        ->toContain('previewTheme');
});
