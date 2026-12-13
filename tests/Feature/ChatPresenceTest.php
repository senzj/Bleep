<?php

it('shows a relative last-online pill on the chat header', function () {
    $layout = file_get_contents(resource_path('js/vue/Chat/layout/Message.vue'));

    expect($layout)
        ->toContain('return `${diffMinutes}m ago`')
        ->toContain('return `${diffHours}h ago`')
        ->toContain('return `${diffDays}d ago`')
        ->toContain("return '7d+'")
        ->toContain('data-chat-presence')
        ->toContain('bg-emerald-500/10 text-emerald-600 dark:text-emerald-400')
        ->toContain('bg-emerald-400');
});

it('uses a softer green for the presence dots in the chat list', function () {
    $nav = file_get_contents(resource_path('js/vue/Chat/layout/Nav.vue'));

    expect($nav)
        ->toContain('bg-emerald-400')
        ->toContain('ring-emerald-400/40')
        ->toContain("? 'bg-emerald-400' : 'bg-gray-400'")
        ->not->toContain('bg-green-500');
});

it('refreshes presence from the server when reverb is not connected', function () {
    $store = file_get_contents(resource_path('js/vue/Chat/store/useMessageStore.js'));

    expect($store)
        ->toContain('presenceFallbackTimer')
        ->toContain("connection.state === 'connected'")
        ->toContain('refreshPresenceSnapshot')
        ->toContain('startPresenceFallback()')
        ->toContain('document.addEventListener(\'visibilitychange\'');
});
