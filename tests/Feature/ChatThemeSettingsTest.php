<?php

it('offers draft, save, undo and cancel for the personal theme', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('draftTheme')
        ->toContain('saveTheme')
        ->toContain('undoTheme')
        ->toContain('cancelTheme')
        ->toContain('previewTheme(draftTheme')
        ->toContain('Theme saved');
});

it('offers gradient controls, image presets and upload', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('GRADIENT_PRESETS')
        ->toContain('data-theme-gradient-angle')
        ->toContain('data-theme-gradient-from')
        ->toContain('data-theme-gradient-to')
        ->toContain('IMAGE_BACKGROUND_PRESETS')
        ->toContain('data-theme-background-upload');
});

it('offers copy, share and admin apply', function () {
    $settings = file_get_contents(resource_path('js/vue/Chat/components/settings/ChatSettings.vue'));

    expect($settings)
        ->toContain('copyMemberTheme')
        ->toContain('shareTheme')
        ->toContain('applyThemeToEveryone')
        ->toContain('Use my own theme')
        ->toContain('Apply to everyone');
});
