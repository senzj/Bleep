<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ChatSystemMessenger;
use Illuminate\Support\Facades\Event;

it('stores and formats a typed system message', function () {
    Event::fake();
    $actor = User::factory()->create(['dname' => 'Alex']);
    $conversation = Conversation::create(['is_group' => true, 'creator_id' => $actor->id]);
    $conversation->participants()->attach($actor->id, ['role' => 'admin']);

    $payload = app(ChatSystemMessenger::class)->post(
        $conversation,
        $actor,
        'theme.personal',
        'Alex changed their chat theme',
        ['actor_id' => $actor->id],
    );

    $message = Message::findOrFail($payload['id']);

    expect($message->type)->toBe('system')
        ->and($message->system_event)->toBe('theme.personal')
        ->and($payload['type'])->toBe('system')
        ->and($payload['system_event'])->toBe('theme.personal')
        ->and($payload['system_meta']['actor_id'])->toBe($actor->id);
});

it('marks group notices as system messages', function () {
    Event::fake();
    $admin = User::factory()->create(['dname' => 'Alex']);
    $member = User::factory()->create(['dname' => 'Sam']);
    $conversation = Conversation::create(['name' => 'Crew', 'is_group' => true, 'creator_id' => $admin->id]);
    $conversation->participants()->attach($admin->id, ['role' => 'admin']);

    $this->actingAs($admin)
        ->postJson("/chat/conversations/{$conversation->id}/members", ['user_id' => $member->id])
        ->assertOk();

    $notice = Message::where('conversation_id', $conversation->id)->latest('id')->first();

    expect($notice->type)->toBe('system')
        ->and($notice->system_event)->toBe('group.notice');
});
