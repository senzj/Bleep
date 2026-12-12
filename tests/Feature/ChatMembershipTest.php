<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

function membershipDirectConversation(User $a, User $b): Conversation
{
    $conversation = Conversation::create([
        'is_group' => false,
        'creator_id' => $a->id,
    ]);

    $conversation->participants()->attach([
        $a->id => ['role' => 'member', 'joined_at' => now()],
        $b->id => ['role' => 'member', 'joined_at' => now()],
    ]);

    return $conversation;
}

function membershipGroupConversation(User $creator, array $members): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Test group',
        'is_group' => true,
        'creator_id' => $creator->id,
    ]);

    $conversation->participants()->attach(
        $creator->id,
        ['role' => 'admin', 'joined_at' => now()],
    );

    foreach ($members as $member) {
        $conversation->participants()->attach($member->id, [
            'role' => 'member',
            'joined_at' => now(),
        ]);
    }

    return $conversation;
}

it('denies a stray third participant access to a direct conversation', function () {
    Event::fake();

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $carol = User::factory()->create();

    $conversation = membershipDirectConversation($alice, $bob);

    // A pivot added outside the normal pairing path must not grant access.
    $conversation->participants()->attach($carol->id, [
        'role' => 'member',
        'joined_at' => now()->addMinute(),
    ]);

    Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Private message',
    ]);

    $this->actingAs($carol)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertForbidden();

    $this->actingAs($carol)
        ->postJson('/messages', [
            'conversation_id' => $conversation->id,
            'body' => 'I should not be here',
        ])
        ->assertForbidden();

    $listed = collect($this->actingAs($carol)->getJson('/chat/conversations')->json('data'));

    expect($listed->pluck('id'))->not->toContain($conversation->id);
});

it('keeps a left group member read-only and unable to react', function () {
    Event::fake();

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $carol = User::factory()->create();

    $conversation = membershipGroupConversation($alice, [$bob, $carol]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $alice->id,
        'body' => 'Group message',
    ]);

    $conversation->participants()->updateExistingPivot($carol->id, [
        'left_at' => now(),
    ]);

    $this->actingAs($carol)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertOk()
        ->assertJsonFragment(['body' => 'Group message']);

    $this->actingAs($carol)
        ->postJson("/messages/{$message->id}/reactions", ['emoji' => '👍'])
        ->assertForbidden();

    $this->actingAs($carol)
        ->postJson('/messages', [
            'conversation_id' => $conversation->id,
            'body' => 'Should not send',
        ])
        ->assertForbidden();
});

it('does not let a direct conversation be turned into a group', function () {
    Event::fake();

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $carol = User::factory()->create();

    $conversation = membershipDirectConversation($alice, $bob);

    $this->actingAs($alice)
        ->postJson("/chat/conversations/{$conversation->id}/members", [
            'user_id' => $carol->id,
        ])
        ->assertStatus(422);

    $conversation->forceFill(['invite_token' => Str::random(40)])->save();

    $this->actingAs($carol)
        ->getJson("/chat/join/{$conversation->invite_token}")
        ->assertNotFound();

    expect($conversation->fresh()->participants()->count())->toBe(2);
});

it('keeps the creator in a direct conversation even when a stray pivot joined first', function () {
    Event::fake();

    $stray = User::factory()->create();
    $bob = User::factory()->create();
    $creator = User::factory()->create();

    $conversation = Conversation::create([
        'is_group' => false,
        'creator_id' => $creator->id,
    ]);

    $conversation->participants()->attach([
        $bob->id => ['role' => 'member', 'joined_at' => now()->subHour()],
        $stray->id => ['role' => 'member', 'joined_at' => now()],
        $creator->id => ['role' => 'member', 'joined_at' => now()->addMinute()],
    ]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $bob->id,
        'body' => 'Still a direct message',
    ]);

    $this->actingAs($creator)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertOk()
        ->assertJsonFragment(['body' => 'Still a direct message']);

    $this->actingAs($creator)
        ->postJson('/messages', [
            'conversation_id' => $conversation->id,
            'body' => 'Creator reply',
        ])
        ->assertCreated();

    $this->actingAs($stray)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertForbidden();

    expect($conversation->directParticipantIds())
        ->toHaveCount(2)
        ->toContain($creator->id, $bob->id)
        ->not->toContain($stray->id);

    $payload = $this->actingAs($creator)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertOk()
        ->json('data.0');

    expect($payload['id'])->toBe($message->id);
});

it('keeps delivery and seen state to the two people in a direct conversation', function () {
    Event::fake();

    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $carol = User::factory()->create();

    $conversation = membershipDirectConversation($alice, $bob);

    $conversation->participants()->attach($carol->id, [
        'role' => 'member',
        'joined_at' => now()->addMinute(),
    ]);

    $message = Message::create([
        'conversation_id' => $conversation->id,
        'sender_id' => $alice->id,
        'body' => 'Direct message',
    ]);

    $now = now();

    MessageDelivery::create([
        'message_id' => $message->id,
        'user_id' => $alice->id,
        'delivered_at' => $now,
        'read_at' => $now,
    ]);

    // Bob has only received it; Carol's read row must not finish the receipt.
    MessageDelivery::create([
        'message_id' => $message->id,
        'user_id' => $bob->id,
        'delivered_at' => $now,
        'read_at' => null,
    ]);

    MessageDelivery::create([
        'message_id' => $message->id,
        'user_id' => $carol->id,
        'delivered_at' => $now,
        'read_at' => $now,
    ]);

    $payload = $this->actingAs($alice)
        ->getJson("/chat/conversations/{$conversation->id}/messages")
        ->assertOk()
        ->json('data.0');

    expect($payload['status'])->toBe('delivered')
        ->and($payload['read_count'])->toBe(0)
        ->and(collect($payload['seen_by'])->pluck('id'))->not->toContain($carol->id);
});
