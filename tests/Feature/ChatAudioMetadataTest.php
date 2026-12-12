<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

function chatAudioUsers(): array
{
    return [
        'alice' => User::factory()->create(),
        'bob' => User::factory()->create(),
    ];
}

function chatAudioConversation(User $a, User $b): Conversation
{
    $conversation = Conversation::create([
        'is_group' => false,
        'creator_id' => $a->id,
    ]);

    $conversation->participants()->attach([$a->id, $b->id]);

    return $conversation;
}

function uploadChatAudio(User $user, array $metadata = [], string $content = 'audio-bytes', int $duration = 215)
{
    return test()->actingAs($user)->postJson('/chat/media', [
        'file' => UploadedFile::fake()->createWithContent('song.mp3', $content),
        'media_kind' => 'audio',
        'media_duration' => $duration,
        'media_metadata' => $metadata ?: [
            'title' => 'Night Drive',
            'artist' => 'Ari Lane',
            'album' => 'Roads',
            'year' => '2026',
            'genre' => 'Synthwave',
        ],
    ]);
}

it('stores audio metadata and the real duration with the upload', function () {
    Storage::fake('public');

    ['alice' => $alice] = chatAudioUsers();

    $response = uploadChatAudio($alice);

    $response->assertOk()
        ->assertJsonPath('data.media_kind', 'audio')
        ->assertJsonPath('data.media_duration', 215)
        ->assertJsonPath('data.media_metadata.title', 'Night Drive')
        ->assertJsonPath('data.media_metadata.artist', 'Ari Lane')
        ->assertJsonPath('data.reused', false);

    expect($response->json('data.content_hash'))->toHaveLength(64);
});

it('persists audio metadata on the message and returns it to the player', function () {
    Event::fake();
    Storage::fake('public');

    ['alice' => $alice, 'bob' => $bob] = chatAudioUsers();
    $conversation = chatAudioConversation($alice, $bob);

    $upload = uploadChatAudio($alice)->json('data');

    $response = $this->actingAs($alice)
        ->postJson('/messages', [
            'conversation_id' => $conversation->id,
            'media_items' => [$upload],
        ])
        ->assertCreated()
        ->assertJsonPath('data.media_items.0.media_duration', 215)
        ->assertJsonPath('data.media_items.0.media_metadata.title', 'Night Drive')
        ->assertJsonPath('data.media_items.0.media_metadata.genre', 'Synthwave');

    expect($response->json('data.media_items.0.content_hash'))->toBe($upload['content_hash']);

    $media = MessageMedia::query()->firstOrFail();

    expect($media->media_metadata)->toMatchArray([
        'title' => 'Night Drive',
        'artist' => 'Ari Lane',
        'album' => 'Roads',
        'year' => '2026',
        'genre' => 'Synthwave',
    ])->and($media->content_hash)->toBe($upload['content_hash']);
});

it('reuses the stored file when the same audio is uploaded again', function () {
    Event::fake();
    Storage::fake('public');

    ['alice' => $alice, 'bob' => $bob] = chatAudioUsers();
    $conversation = chatAudioConversation($alice, $bob);

    $first = uploadChatAudio($alice)->json('data');

    $this->actingAs($alice)->postJson('/messages', [
        'conversation_id' => $conversation->id,
        'media_items' => [$first],
    ])->assertCreated();

    $second = uploadChatAudio($alice);

    $second->assertOk()
        ->assertJsonPath('data.reused', true)
        ->assertJsonPath('data.media_path', $first['media_path']);

    expect(Storage::disk('public')->allFiles('chat/media'))->toHaveCount(1);
});

it('replaces the stored audio only when the new upload is higher quality', function () {
    Event::fake();
    Storage::fake('public');

    ['alice' => $alice, 'bob' => $bob] = chatAudioUsers();
    $conversation = chatAudioConversation($alice, $bob);

    $first = uploadChatAudio($alice, content: str_repeat('a', 120))->json('data');

    $this->actingAs($alice)->postJson('/messages', [
        'conversation_id' => $conversation->id,
        'media_items' => [$first],
    ])->assertCreated();

    $better = uploadChatAudio($alice, content: str_repeat('b', 480))->json('data');

    expect($better['media_path'])->not->toBe($first['media_path'])
        ->and(Storage::disk('public')->exists($first['media_path']))->toBeFalse()
        ->and(Storage::disk('public')->exists($better['media_path']))->toBeTrue();

    $media = MessageMedia::query()->firstOrFail();

    expect($media->media_path)->toBe($better['media_path'])
        ->and($media->content_hash)->toBe($better['content_hash']);
});

it('keeps the higher quality copy when a smaller version is uploaded later', function () {
    Event::fake();
    Storage::fake('public');

    ['alice' => $alice, 'bob' => $bob] = chatAudioUsers();
    $conversation = chatAudioConversation($alice, $bob);

    $first = uploadChatAudio($alice, content: str_repeat('a', 480))->json('data');

    $this->actingAs($alice)->postJson('/messages', [
        'conversation_id' => $conversation->id,
        'media_items' => [$first],
    ])->assertCreated();

    $smaller = uploadChatAudio($alice, content: str_repeat('b', 120))->json('data');

    expect($smaller['media_path'])->toBe($first['media_path']);

    $media = MessageMedia::query()->firstOrFail();

    expect($media->media_path)->toBe($first['media_path'])
        ->and($media->content_hash)->toBe($first['content_hash'])
        ->and(Storage::disk('public')->allFiles('chat/media'))->toHaveCount(1);
});

it('does not delete a deduped file while another message still uses it', function () {
    Event::fake();
    Storage::fake('public');

    ['alice' => $alice, 'bob' => $bob] = chatAudioUsers();
    $conversation = chatAudioConversation($alice, $bob);

    $upload = uploadChatAudio($alice)->json('data');

    $first = $this->actingAs($alice)->postJson('/messages', [
        'conversation_id' => $conversation->id,
        'media_items' => [$upload],
    ])->assertCreated()->json('data');

    $this->actingAs($alice)->postJson('/messages', [
        'conversation_id' => $conversation->id,
        'media_items' => [$upload],
    ])->assertCreated();

    $this->actingAs($alice)
        ->deleteJson("/messages/{$first['id']}")
        ->assertOk();

    expect(Storage::disk('public')->exists($upload['media_path']))->toBeTrue();

    $last = Message::query()->latest('id')->firstOrFail();

    $this->actingAs($alice)
        ->deleteJson("/messages/{$last->id}")
        ->assertOk();

    expect(Storage::disk('public')->exists($upload['media_path']))->toBeFalse();
});

it('renders audio metadata on an info button with a missing-tag fallback', function () {
    $audio = file_get_contents(resource_path('js/vue/Chat/components/media/Audio.vue'));

    expect($audio)
        ->toContain('metadataRows')
        ->toContain('Not provided by the user')
        ->toContain('name="info"')
        ->toContain('formatDuration(duration)');

    $input = file_get_contents(resource_path('js/vue/Chat/components/input/MessageInput.vue'));

    expect($input)
        ->toContain('readAudioMetadata')
        ->toContain('[duration, metadata]');
});
