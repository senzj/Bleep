<?php

it('discards recordings shorter than half a second', function () {
    $recorder = file_get_contents(resource_path('js/vue/Chat/components/input/VoiceRecorder.vue'));

    expect($recorder)
        ->toContain('const MIN_VOICE_MS = 500;')
        ->toContain("'Voice message too short'")
        ->toContain('window.showToast')
        ->not->toContain('const minDurationMs = 350;');
});
