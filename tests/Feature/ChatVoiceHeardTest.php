<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use App\Services\Chat\ChatMessageFormatter;

it('marks a received voice message heard for the viewer only', function () {
    $sender = User::factory()->create();
    $receiver = User::factory()->create();
    $conversation = Conversation::create(['is_group' => false, 'creator_id' => $sender->id]);
    $conversation->participants()->attach([$sender->id, $receiver->id]);

    $message = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $sender->id]);
    $message->mediaItems()->create([
        'media_path' => 'voice/note.webm',
        'media_type' => 'audio/webm',
        'media_kind' => 'voice',
    ]);
    MessageDelivery::insert([
        ['message_id' => $message->id, 'user_id' => $sender->id, 'read_at' => now()],
        ['message_id' => $message->id, 'user_id' => $receiver->id, 'read_at' => null],
    ]);

    $formatted = ChatMessageFormatter::format($message->fresh(), $receiver->id);
    expect($formatted['voice_heard'])->toBeFalse();

    $this->actingAs($receiver)
        ->postJson("/messages/{$message->id}/heard")
        ->assertOk()
        ->assertJson(['voice_heard' => true]);

    expect(MessageDelivery::where('message_id', $message->id)->where('user_id', $receiver->id)->first()->voice_heard_at)->not->toBeNull();

    $senderView = ChatMessageFormatter::format($message->fresh(), $sender->id);
    expect($senderView['voice_heard'])->toBeTrue();
});

it('forbids marking a voice message heard from outside the conversation', function () {
    $sender = User::factory()->create();
    $outsider = User::factory()->create();
    $conversation = Conversation::create(['is_group' => false, 'creator_id' => $sender->id]);
    $conversation->participants()->attach($sender->id);
    $message = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $sender->id]);
    $message->mediaItems()->create(['media_path' => 'voice/note.webm', 'media_type' => 'audio/webm', 'media_kind' => 'voice']);

    $this->actingAs($outsider)
        ->postJson("/messages/{$message->id}/heard")
        ->assertForbidden();
});
