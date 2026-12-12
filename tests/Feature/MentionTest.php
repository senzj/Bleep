<?php

use App\Enums\NotificationType;
use App\Events\Chat\MessageSent;
use App\Events\Notifications\NotificationCreated;
use App\Models\Bleep;
use App\Models\Conversation;
use App\Models\Following;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use App\Services\Mentions\MentionService;
use Illuminate\Support\Facades\Event;

function mentionConversation(User $owner, array $members = []): Conversation
{
    $conversation = Conversation::create([
        'name' => 'Mention room',
        'is_group' => $members !== [],
        'creator_id' => $owner->id,
    ]);

    $conversation->participants()->attach($owner->id, ['role' => 'admin', 'joined_at' => now()]);

    foreach ($members as $member) {
        $conversation->participants()->attach($member->id, ['role' => 'member', 'joined_at' => now()]);
    }

    return $conversation;
}

it('extracts mention usernames without matching emails or words', function () {
    expect(MentionService::usernames('hey @alice and @bob.doe, mail me at me@example.com'))
        ->toBe(['alice', 'bob.doe'])
        ->and(MentionService::usernames('@alice @alice again'))->toBe(['alice'])
        ->and(MentionService::usernames('ask @mary-jane about it'))->toBe(['mary-jane'])
        ->and(MentionService::usernames(null))->toBe([]);
});

it('records chat mentions and notifies the people named', function () {
    Event::fake([MessageSent::class, NotificationCreated::class]);

    $sender = User::factory()->create();
    $alice = User::factory()->create(['username' => 'alice']);
    $outsider = User::factory()->create(['username' => 'outsider']);
    $conversation = mentionConversation($sender, [$alice]);

    $response = $this->actingAs($sender)
        ->postJson('/messages', [
            'conversation_id' => $conversation->id,
            'body' => 'hey @alice, @outsider is not here',
        ])
        ->assertCreated();

    $message = Message::sole();

    expect($response->json('data.mentions'))->toHaveCount(1)
        ->and($response->json('data.mentions.0.username'))->toBe('alice');

    $this->assertDatabaseHas('message_mentions', [
        'message_id' => $message->id,
        'user_id' => $alice->id,
    ]);

    $this->assertDatabaseMissing('message_mentions', [
        'message_id' => $message->id,
        'user_id' => $outsider->id,
    ]);

    $notification = Notification::where('user_id', $alice->id)->sole();

    expect($notification->type)->toBe(NotificationType::ChatMentioned)
        ->and($notification->url)->toContain('?message='.$message->id)
        ->and(Notification::where('user_id', $outsider->id)->exists())->toBeFalse();
});

it('records comment mentions and keeps the bleep author to one notification', function () {
    Event::fake([NotificationCreated::class]);

    $author = User::factory()->create(['username' => 'author']);
    $commenter = User::factory()->create();
    $target = User::factory()->create(['username' => 'target']);
    $bleep = Bleep::factory()->for($author)->create();

    $this->actingAs($commenter)
        ->postJson("/bleeps/comments/{$bleep->id}/post", [
            'message' => 'hi @target and @author',
            'is_anonymous' => false,
            'is_nsfw' => false,
        ])
        ->assertSuccessful();

    $comment = $bleep->comments()->sole();

    $this->assertDatabaseHas('comment_mentions', [
        'comment_id' => $comment->id,
        'user_id' => $target->id,
    ]);

    $this->assertDatabaseHas('comment_mentions', [
        'comment_id' => $comment->id,
        'user_id' => $author->id,
    ]);

    expect(Notification::where('user_id', $target->id)->sole()->type)->toBe(NotificationType::CommentMentioned)
        ->and(Notification::where('user_id', $target->id)->sole()->url)->toContain('?comment='.$comment->id)
        ->and(Notification::where('user_id', $author->id)->where('type', NotificationType::BleepCommented)->exists())->toBeTrue()
        ->and(Notification::where('user_id', $author->id)->where('type', NotificationType::CommentMentioned)->exists())->toBeFalse();
});

it('ranks friends ahead of strangers in mention suggestions', function () {
    $viewer = User::factory()->create(['username' => 'viewer', 'dname' => 'Viewer']);
    $friend = User::factory()->create(['username' => 'friend', 'dname' => 'Friend']);
    $stranger = User::factory()->create(['username' => 'stranger', 'dname' => 'Stranger']);

    Following::create(['follower_id' => $viewer->id, 'followed_id' => $friend->id]);
    Following::create(['follower_id' => $friend->id, 'followed_id' => $viewer->id]);

    $ids = collect(
        $this->actingAs($viewer)
            ->getJson('/api/mentions/suggest')
            ->assertSuccessful()
            ->json('data')
    )->pluck('id')->all();

    expect($ids)->toContain($friend->id)
        ->and($ids)->toContain($stranger->id)
        ->and(array_search($friend->id, $ids, true))->toBeLessThan(array_search($stranger->id, $ids, true));

    $filtered = $this->actingAs($viewer)
        ->getJson('/api/mentions/suggest?q=fri')
        ->assertSuccessful()
        ->json('data');

    expect($filtered)->toHaveCount(1)
        ->and($filtered[0]['username'])->toBe('friend');
});

it('renders mentions in bold without binding html', function () {
    $util = file_get_contents(resource_path('js/utils/mentions.js'));
    $chat = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageContent.vue'));
    $card = file_get_contents(resource_path('js/vue/Bleeps/comments/component/Card.vue'));

    expect($util)
        ->toContain('export function mentionSegments')
        ->toContain('mention: true')
        ->toContain('A-Za-z0-9_.-');

    expect($chat)
        ->toContain("import { mentionSegments } from '../../../../utils/mentions.js'")
        ->toContain('mentionSegments(props.message.body)')
        ->toContain('<strong')
        ->not->toContain('v-html');

    expect($card)
        ->toContain("import { mentionSegments } from '../../../../utils/mentions.js'")
        ->toContain('mentionSegments(props.comment.message)')
        ->toContain('<strong')
        ->not->toContain('v-html');
});

it('suggests conversation participants in the chat composer', function () {
    $input = file_get_contents(resource_path('js/vue/Chat/components/input/MessageInput.vue'));
    $area = file_get_contents(resource_path('js/vue/Chat/components/input/TextAreaInput.vue'));

    expect($input)
        ->toContain('const mentionCandidates = computed')
        ->toContain('conversation.participants')
        ->toContain(':mentions="mentionCandidates"');

    expect($area)
        ->toContain('mentions: {')
        ->toContain('mentionQuery')
        ->toContain('ArrowDown')
        ->toContain('choose(suggestions.value[highlighted.value])')
        ->toContain('aria-label="Mention someone"')
        ->toMatch('/@\\{\\{ user\\.username \\}\\}/');
});

it('wires the @ picker into the comment composers', function () {
    $create = file_get_contents(resource_path('js/vue/Bleeps/comments/form/Create.vue'));
    $card = file_get_contents(resource_path('js/vue/Bleeps/comments/component/Card.vue'));
    $picker = file_get_contents(resource_path('js/vue/composables/useMentionPicker.js'));

    expect($picker)
        ->toContain('/api/mentions/suggest')
        ->toContain('ArrowDown')
        ->toContain('selectionStart');

    foreach ([$create, $card] as $source) {
        expect($source)
            ->toContain('useMentionPicker')
            ->toContain('MentionSuggestions');
    }

    expect($create)->toContain('@choose="mentions.choose"');

    expect($card)
        ->toContain('@choose="replyMentions.choose"')
        ->toContain('@choose="editMentions.choose"');
});

it('deep-links and highlights mentioned content', function () {
    $app = file_get_contents(resource_path('js/vue/Chat/App.vue'));
    $card = file_get_contents(resource_path('js/vue/Bleeps/comments/component/Card.vue'));
    $badge = file_get_contents(resource_path('js/notifications/badge.js'));

    expect($app)
        ->toContain("searchParams.get('message')")
        ->toContain('requestMessageJump');

    expect($card)
        ->toContain("URLSearchParams(window.location.search).get('comment')")
        ->toContain('scrollIntoView')
        ->toContain('comment-highlight');

    expect($badge)
        ->toContain("'chat.mentioned'")
        ->toContain("'comment.mentioned'")
        ->toContain("document.visibilityState === 'visible'")
        ->toContain('showToast');
});
