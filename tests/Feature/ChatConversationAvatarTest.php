<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

it('lets any participant change the conversation photo', function () {
    Event::fake();
    Storage::fake('public');
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $conversation = Conversation::create(['is_group' => false, 'creator_id' => $alice->id]);
    $conversation->participants()->attach([$alice->id, $bob->id]);

    $this->actingAs($bob)
        ->post("/chat/conversations/{$conversation->id}/avatar", [
            'image' => UploadedFile::fake()->image('photo.jpg', 400, 400),
        ], ['Accept' => 'application/json'])
        ->assertOk();

    expect($conversation->fresh()->avatar_path)->not->toBeNull();
    expect(Message::where('system_event', 'conversation.avatar')->count())->toBe(1);
});

it('forbids outsiders from changing the photo', function () {
    Storage::fake('public');
    $alice = User::factory()->create();
    $outsider = User::factory()->create();
    $conversation = Conversation::create(['is_group' => false, 'creator_id' => $alice->id]);
    $conversation->participants()->attach($alice->id);

    $this->actingAs($outsider)
        ->post("/chat/conversations/{$conversation->id}/avatar", [
            'image' => UploadedFile::fake()->image('photo.jpg'),
        ], ['Accept' => 'application/json'])
        ->assertForbidden();
});
