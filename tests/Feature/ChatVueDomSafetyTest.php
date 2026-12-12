<?php

/*
 * Lucide swaps <i data-lucide> elements for <svg> nodes. Doing that inside
 * markup Vue owns detaches nodes Vue still holds; the next patch then throws
 * "Cannot read properties of null (reading 'nextSibling')" (seen when opening
 * the conversation settings panel). The chat app must render its icons through
 * <LucideIcons> and never let the global Lucide pass rewrite its DOM.
 */

it('renders every chat icon through the Vue component', function () {
    $files = [
        resource_path('js/vue/Chat/App.vue'),
        resource_path('js/vue/Chat/layout/Nav.vue'),
        resource_path('js/vue/Chat/layout/Message.vue'),
        resource_path('js/vue/Chat/components/modals/CreateGroupChat.vue'),
    ];

    foreach ($files as $file) {
        $source = file_get_contents($file);

        expect($source)
            ->not->toContain('data-lucide=')
            ->not->toContain('v-lucide');
    }
});

it('never re-renders an icon lucide already turned into svg', function () {
    $source = file_get_contents(resource_path('js/lucideicons.js'));

    expect($source)
        ->toContain("el.tagName !== 'svg'")
        ->toContain('queued.has(el)');
});
