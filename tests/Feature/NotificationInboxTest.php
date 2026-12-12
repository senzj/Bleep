<?php

use App\Enums\NotificationAudience;
use App\Enums\NotificationCategory;
use App\Enums\NotificationType;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Event;

function inboxNotification(User $user, array $attributes = []): Notification
{
    return Notification::create(array_merge([
        'user_id' => $user->id,
        'type' => NotificationType::UserFollowed,
        'audience' => NotificationAudience::User,
        'category' => NotificationCategory::Follow,
        'group_key' => null,
        'group_count' => 1,
        'data' => [],
    ], $attributes));
}

beforeEach(function () {
    Event::fake();
});

it('requires authentication for the inbox and its api', function () {
    $this->get(route('notifications.index'))->assertRedirect(route('login'));
    $this->getJson(route('notifications.inbox'))->assertUnauthorized();
    $this->getJson(route('notifications.data'))->assertUnauthorized();
    $this->getJson(route('notifications.unread-count'))->assertUnauthorized();
    $this->postJson(route('notifications.read-all'))->assertUnauthorized();
});

it('renders the page-based inbox shell without server-rendered rows', function () {
    $user = User::factory()->create();

    inboxNotification($user, ['data' => ['actor_name' => 'Alice']]);

    $response = $this->actingAs($user)->get(route('notifications.index'));

    $response->assertOk()
        ->assertSee('id="notifications-page"', false)
        ->assertSee(route('notifications.inbox'), false)
        ->assertSee('data-notification-list', false)
        ->assertSee('data-notification-mark-all', false)
        ->assertSee('id="notification-row-template"', false)
        ->assertSee('data-row-details', false)
        ->assertSee('data-row-action', false)
        ->assertDontSee('data-notification-id=', false)
        ->assertDontSee('notificationsBell', false);
});

it('returns only the signed in user notifications from the inbox api', function () {
    $user = User::factory()->create();
    $actor = User::factory()->create(['dname' => 'Alice']);

    inboxNotification($user, [
        'actor_id' => $actor->id,
        'url' => route('user.profile', ['username' => $actor->username]),
        'data' => ['actor_name' => 'Alice'],
    ]);
    inboxNotification(User::factory()->create(), [
        'data' => ['actor_name' => 'Mallory'],
    ]);

    $response = $this->actingAs($user)->getJson(route('notifications.inbox'));

    $response->assertOk()
        ->assertJsonCount(1, 'notifications')
        ->assertJsonPath('notifications.0.title', 'Alice followed you')
        ->assertJsonPath('notifications.0.read', false)
        ->assertJsonPath('notifications.0.requires_navigation', true);

    expect(collect($response->json('notifications'))->pluck('title'))
        ->not->toContain('Mallory followed you');
});

it('filters the inbox api by unread state', function () {
    $user = User::factory()->create();

    inboxNotification($user, ['data' => ['actor_name' => 'UnreadActor']]);
    inboxNotification($user, [
        'data' => ['actor_name' => 'ReadActor'],
        'read_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->getJson(route('notifications.inbox', ['filter' => 'unread']));

    $response->assertOk()->assertJsonCount(1, 'notifications');

    expect($response->json('notifications.0.title'))->toBe('UnreadActor followed you');

    $this->actingAs($user)
        ->get(route('notifications.index', ['filter' => 'unread']))
        ->assertOk()
        ->assertSee('data-filter="unread"', false);
});

it('shows the staff filter and staff rows only to staff', function () {
    $member = User::factory()->create(['role' => 'user']);
    $moderator = User::factory()->create(['role' => 'moderator']);

    inboxNotification($member, [
        'data' => ['actor_name' => 'Alice'],
    ]);

    inboxNotification($moderator, [
        'type' => NotificationType::ReportSubmitted,
        'audience' => NotificationAudience::Moderator,
        'category' => NotificationCategory::Moderation,
        'data' => ['subject_label' => 'bleep'],
    ]);

    $memberPage = $this->actingAs($member)->get(route('notifications.index'));

    $memberPage->assertOk()
        ->assertDontSee('filter=staff', false);

    $this->actingAs($member)
        ->getJson(route('notifications.inbox', ['filter' => 'staff']))
        ->assertOk()
        ->assertJsonPath('filter', 'all')
        ->assertJsonPath('notifications.0.title', 'Alice followed you');

    $moderatorPage = $this->actingAs($moderator)->get(route('notifications.index', ['filter' => 'staff']));

    $moderatorPage->assertOk()
        ->assertSee('filter=staff', false)
        ->assertSee('data-filter="staff"', false);

    $this->actingAs($moderator)
        ->getJson(route('notifications.inbox', ['filter' => 'staff']))
        ->assertOk()
        ->assertJsonPath('filter', 'staff')
        ->assertJsonPath('notifications.0.title', 'A new report needs review');
});

it('ignores an unknown inbox filter', function () {
    $user = User::factory()->create();

    inboxNotification($user, ['data' => ['actor_name' => 'Alice']]);

    $this->actingAs($user)
        ->getJson(route('notifications.inbox', ['filter' => 'nonsense']))
        ->assertOk()
        ->assertJsonPath('filter', 'all')
        ->assertJsonPath('notifications.0.title', 'Alice followed you');
});

it('paginates the inbox api for load more', function () {
    $user = User::factory()->create();

    foreach (range(1, 25) as $index) {
        inboxNotification($user, ['data' => ['actor_name' => "Actor {$index}"]]);
    }

    $first = $this->actingAs($user)
        ->getJson(route('notifications.inbox', ['per_page' => 10]));

    $first->assertOk()
        ->assertJsonCount(10, 'notifications')
        ->assertJsonPath('page', 1)
        ->assertJsonPath('has_more', true)
        ->assertJsonPath('next_page', 2)
        ->assertJsonPath('total', 25);

    $this->actingAs($user)
        ->getJson(route('notifications.inbox', ['per_page' => 10, 'page' => 3]))
        ->assertOk()
        ->assertJsonCount(5, 'notifications')
        ->assertJsonPath('has_more', false)
        ->assertJsonPath('next_page', null);
});

it('returns expanded details and navigation labels for actionable notifications', function () {
    $user = User::factory()->create();

    inboxNotification($user, [
        'type' => NotificationType::BleepShared,
        'audience' => NotificationAudience::User,
        'category' => NotificationCategory::Social,
        'url' => route('post', ['id' => 42]),
        'data' => [
            'actor_name' => 'Alice',
            'excerpt' => 'A shared bleep',
            'anonymous' => false,
        ],
    ]);

    inboxNotification($user, [
        'type' => NotificationType::ProfileVisited,
        'audience' => NotificationAudience::User,
        'category' => NotificationCategory::Visits,
        'url' => route('user.profile', ['username' => 'alice']),
        'data' => ['actor_name' => 'Alice'],
    ]);

    inboxNotification($user, [
        'type' => NotificationType::SignedIn,
        'audience' => NotificationAudience::User,
        'category' => NotificationCategory::Account,
        'url' => route('settings.devices'),
        'data' => [
            'device' => 'Windows · Chrome',
            'ip' => '203.0.113.10',
        ],
    ]);

    inboxNotification($user, [
        'type' => NotificationType::WarningIssued,
        'audience' => NotificationAudience::User,
        'category' => NotificationCategory::Moderation,
        'url' => route('notifications.index'),
        'data' => [
            'reason' => 'Spam',
            'strikes' => 2,
        ],
    ]);

    $response = $this->actingAs($user)->getJson(route('notifications.inbox'));
    $items = collect($response->json('notifications'))->keyBy('type');

    $response->assertOk();

    // Social activity is fully described by the title/body, so it carries no
    // "Content / Category / Received" detail rows.
    expect($items['bleep.shared']['requires_navigation'])->toBeTrue()
        ->and($items['bleep.shared']['action_label'])->toBe('View bleep')
        ->and($items['bleep.shared']['is_social'])->toBeTrue()
        ->and($items['bleep.shared']['details'])->toBe([]);

    expect($items['profile.visited']['action_label'])->toBe('View profile')
        ->and($items['account.signed_in']['action_label'])->toBe('Review account security')
        ->and(collect($items['account.signed_in']['details'])->pluck('value'))
        ->toContain('Windows · Chrome')
        ->and(collect($items['account.signed_in']['details'])->pluck('value'))
        ->toContain('203.0.113.10');

    // Warnings already live on the inbox page, so they expand in place rather
    // than offering a pointless link back to the same page.
    expect($items['moderation.warned']['requires_navigation'])->toBeFalse()
        ->and($items['moderation.warned']['action_label'])->toBeNull()
        ->and(collect($items['moderation.warned']['details'])->pluck('value'))->toContain('Spam');
});

it('returns the latest notifications and unread count for legacy clients', function () {
    $user = User::factory()->create();

    foreach (range(1, 12) as $index) {
        inboxNotification($user, [
            'data' => ['actor_name' => "Actor {$index}"],
            'read_at' => $index % 2 === 0 ? now() : null,
        ]);
    }

    $response = $this->actingAs($user)->getJson(route('notifications.data'));

    $response->assertOk()
        ->assertJsonCount(8, 'notifications')
        ->assertJsonPath('unread_count', 6);

    $this->actingAs($user)
        ->getJson(route('notifications.data', ['limit' => 100]))
        ->assertOk()
        ->assertJsonCount(12, 'notifications');
});

it('returns the unread count only', function () {
    $user = User::factory()->create();

    inboxNotification($user);
    inboxNotification($user);

    $this->actingAs($user)
        ->getJson(route('notifications.unread-count'))
        ->assertOk()
        ->assertJsonPath('unread_count', 2);
});

it('marks one notification as read without touching updated_at', function () {
    $user = User::factory()->create();
    $notification = inboxNotification($user);
    $updatedAt = $notification->updated_at;

    $this->actingAs($user)
        ->postJson(route('notifications.read', ['notification' => $notification->id]))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    $notification->refresh();

    expect($notification->read_at)->not->toBeNull()
        ->and($notification->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('does not let a user mark someone else notification as read', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $notification = inboxNotification($owner);

    $this->actingAs($intruder)
        ->postJson(route('notifications.read', ['notification' => $notification->id]))
        ->assertNotFound();

    expect($notification->fresh()->read_at)->toBeNull();
});

it('marks every notification as read', function () {
    $user = User::factory()->create();

    inboxNotification($user);
    inboxNotification($user);
    inboxNotification(User::factory()->create());

    $this->actingAs($user)
        ->postJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJsonPath('updated', 2)
        ->assertJsonPath('unread_count', 0);

    expect(Notification::where('user_id', $user->id)->whereNull('read_at')->count())->toBe(0);
});

it('offers a message action only to friends', function () {
    $user = User::factory()->create();
    $friend = User::factory()->create(['dname' => 'Friend']);
    $stranger = User::factory()->create(['dname' => 'Stranger']);

    // Mutual follow makes the actor a friend.
    $user->following()->attach($friend->id);
    $friend->following()->attach($user->id);

    // One-way follow stays a stranger.
    $stranger->following()->attach($user->id);

    inboxNotification($user, [
        'actor_id' => $friend->id,
        'data' => ['actor_name' => 'Friend'],
    ]);
    inboxNotification($user, [
        'actor_id' => $stranger->id,
        'data' => ['actor_name' => 'Stranger'],
    ]);

    $items = collect($this->actingAs($user)
        ->getJson(route('notifications.inbox'))
        ->assertOk()
        ->json('notifications'))
        ->keyBy('actor.id');

    expect($items[$friend->id]['can_message'])->toBeTrue()
        ->and($items[$friend->id]['message_url'])->toBe(route('chat.conversations.direct'))
        ->and($items[$stranger->id]['can_message'])->toBeFalse();
});

it('links the navigation bell to the notification page instead of a dropdown', function () {
    $user = User::factory()->create();

    inboxNotification($user, [
        'url' => route('notifications.index'),
        'data' => ['actor_name' => 'Alice'],
    ]);

    $body = $this->actingAs($user)->get(route('home'))->assertOk()->getContent();

    expect($body)->toContain('data-notifications-link')
        ->and($body)->toContain('nav-notification-unread-badge')
        ->and($body)->toContain(route('notifications.index'))
        ->and($body)->not->toContain('data-quick-notification-badge')
        ->and($body)->not->toContain('notificationsBell');
});
