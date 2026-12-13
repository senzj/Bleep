<?php

it('draws a waveform that fills with playback progress', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->toContain('waveformBars')
        ->toContain('voice-waveform')
        ->toContain('is-played')
        ->toContain('timeupdate')
        ->toContain('currentTime / duration');
});

it('alternates between two speaker states while playing', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->toContain("['volume-1', 'volume-2']")
        ->not->toContain("'volume', 'volume-1'")
        ->toContain('speakerFrame')
        ->toContain('prefers-reduced-motion');
});

it('draws thicker waveform bars so progress is easy to see', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->toContain('w-0.75')
        ->toContain('bg-base-content/25')
        ->toContain('const barCount = 32');
});

it('tints unheard waveforms and returns them to grey once heard', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->toContain("unheard ? 'bg-red-600' : 'bg-base-content/25'")
        ->toContain('data-voice-unheard')
        ->toContain('markHeard');
});

it('spans the bubble and centres a taller waveform', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));
    $media = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageMedia.vue'));

    expect($voice)
        ->toContain('flex w-64 max-w-full min-w-0 items-center gap-2')
        ->toContain('voice-waveform flex h-6 min-w-0 flex-1 items-center')
        ->toContain('h-6')
        ->not->toContain('bubbleWidth');

    expect($media)->toContain("isVoiceItem(normalizedItems[0]) ? 'w-full' : ''");

    $bubble = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageBubble.vue'));
    $css = file_get_contents(resource_path('css/layout/chat.css'));

    expect($bubble)->toContain("hasVoice ? 'chat-bubble-voice w-full' : 'w-fit'");
    expect($css)->toContain('.chat .chat-bubble.chat-bubble-voice')
        ->toContain('max-width: min(100%, 19rem);');
});

it('keeps the played portion in sync when webm duration is unknown', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->toContain('displayDuration.value')
        ->toContain('Math.min(1, Math.max(0, currentTime / duration))')
        ->toContain('seekFromEvent')
        ->toContain('@click.stop="seekFromEvent"');
});

it('fills the waveform with progress and replays from the start', function () {
    $voice = file_get_contents(resource_path('js/vue/Chat/components/media/VoiceMessage.vue'));

    expect($voice)
        ->not->toContain('const hasPlayed')
        ->toContain("? 'is-played bg-current'")
        ->toContain('audio.ended')
        ->toContain('audio.currentTime = 0');
});
