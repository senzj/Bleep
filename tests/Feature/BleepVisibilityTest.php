<?php

use App\Enums\BleepVisibility;
use App\Models\Bleep;
use App\Models\BleepMedia;
use App\Models\Comments;
use App\Models\Following;
use App\Models\FollowRequest;
use App\Models\Repost;
use App\Models\User;
use App\Models\UserPreferences;
use Illuminate\Support\Facades\Storage;

function visibilityPrivateAuthor(): User
{
    $user = User::factory()->create();
    $user->preferences()->create([
        ...UserPreferences::defaults(),
        'private_profile' => true,
    ]);

    return $user;
}

function visibilityPost(User $author, BleepVisibility $visibility, string $message): Bleep
{
    return Bleep::factory()->for($author)->create([
        'message' => $message,
        'is_anonymous' => false,
        'visibility' => $visibility->value,
    ]);
}

function visibilitySelectHtml(string $html, string $id): string
{
    preg_match('/<select[^>]*id="'.preg_quote($id, '/').'".*?<\/select>/s', $html, $matches);

    return $matches[0] ?? '';
}

it('exposes visibility labels and icons', function () {
    expect(BleepVisibility::Everyone->label())->toBe('Everyone')
        ->and(BleepVisibility::Everyone->icon())->toBe('globe')
        ->and(BleepVisibility::Followers->label())->toBe('Followers only')
        ->and(BleepVisibility::Followers->icon())->toBe('users')
        ->and(BleepVisibility::OnlyMe->label())->toBe('Only me')
        ->and(BleepVisibility::OnlyMe->icon())->toBe('lock');
});

it('defaults the visibility column to everyone', function () {
    $author = User::factory()->create();
    $bleep = $author->bleeps()->create(['message' => 'Column default post']);

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::Everyone);
});

it('enforces post visibility rules in isVisibleTo', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    $follower = User::factory()->create();
    $pendingRequester = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    FollowRequest::create([
        'requester_id' => $pendingRequester->id,
        'target_id' => $author->id,
        'status' => 'pending',
    ]);

    $everyone = visibilityPost($author, BleepVisibility::Everyone, 'Everyone post');
    $followers = visibilityPost($author, BleepVisibility::Followers, 'Followers post');
    $onlyMe = visibilityPost($author, BleepVisibility::OnlyMe, 'Only me post');

    expect($everyone->isVisibleTo(null))->toBeTrue()
        ->and($everyone->isVisibleTo($other))->toBeTrue()
        ->and($followers->isVisibleTo(null))->toBeFalse()
        ->and($followers->isVisibleTo($other))->toBeFalse()
        ->and($followers->isVisibleTo($follower))->toBeTrue()
        ->and($followers->isVisibleTo($pendingRequester))->toBeFalse()
        ->and($onlyMe->isVisibleTo(null))->toBeFalse()
        ->and($onlyMe->isVisibleTo($other))->toBeFalse()
        ->and($onlyMe->isVisibleTo($follower))->toBeFalse()
        ->and($onlyMe->isVisibleTo($author))->toBeTrue()
        ->and($everyone->isVisibleTo($author))->toBeTrue()
        ->and($followers->isVisibleTo($author))->toBeTrue();
});

it('combines private profile rules with post visibility', function () {
    $author = visibilityPrivateAuthor();
    $other = User::factory()->create();
    $follower = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    $legacyEveryone = visibilityPost($author, BleepVisibility::Everyone, 'Private legacy post');
    $followers = visibilityPost($author, BleepVisibility::Followers, 'Private followers post');
    $onlyMe = visibilityPost($author, BleepVisibility::OnlyMe, 'Private only me post');

    expect($legacyEveryone->isVisibleTo(null))->toBeFalse()
        ->and($legacyEveryone->isVisibleTo($other))->toBeFalse()
        ->and($legacyEveryone->isVisibleTo($follower))->toBeTrue()
        ->and($followers->isVisibleTo($other))->toBeFalse()
        ->and($followers->isVisibleTo($follower))->toBeTrue()
        ->and($onlyMe->isVisibleTo($follower))->toBeFalse()
        ->and($onlyMe->isVisibleTo($author))->toBeTrue();
});

it('hides blocked users even when post visibility allows them', function () {
    $author = User::factory()->create();
    $viewer = User::factory()->create();
    $bleep = visibilityPost($author, BleepVisibility::Everyone, 'Blocked viewer post');

    $author->blockedUsers()->create(['blocked_id' => $viewer->id]);

    expect($bleep->isVisibleTo($viewer))->toBeFalse()
        ->and(Bleep::query()->visibleTo($viewer)->pluck('id')->all())->not->toContain($bleep->id);
});

it('mirrors visibility rules in the visibleTo scope', function () {
    $publicAuthor = User::factory()->create();
    $privateAuthor = visibilityPrivateAuthor();
    $viewer = User::factory()->create();
    $follower = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $privateAuthor->id,
    ]);

    $publicEveryone = visibilityPost($publicAuthor, BleepVisibility::Everyone, 'Scope public everyone');
    $publicFollowers = visibilityPost($publicAuthor, BleepVisibility::Followers, 'Scope public followers');
    $publicOnlyMe = visibilityPost($publicAuthor, BleepVisibility::OnlyMe, 'Scope public only me');
    $privateEveryone = visibilityPost($privateAuthor, BleepVisibility::Everyone, 'Scope private everyone');
    $privateFollowers = visibilityPost($privateAuthor, BleepVisibility::Followers, 'Scope private followers');
    $privateOnlyMe = visibilityPost($privateAuthor, BleepVisibility::OnlyMe, 'Scope private only me');

    expect(Bleep::query()->visibleTo(null)->pluck('id')->all())
        ->toEqualCanonicalizing([$publicEveryone->id]);

    expect(Bleep::query()->visibleTo($viewer)->pluck('id')->all())
        ->toEqualCanonicalizing([$publicEveryone->id]);

    expect(Bleep::query()->visibleTo($follower)->pluck('id')->all())
        ->toEqualCanonicalizing([
            $publicEveryone->id,
            $privateEveryone->id,
            $privateFollowers->id,
        ]);

    expect(Bleep::query()->visibleTo($publicAuthor)->pluck('id')->all())
        ->toEqualCanonicalizing([$publicEveryone->id, $publicFollowers->id, $publicOnlyMe->id]);

    expect(Bleep::query()->visibleTo($privateAuthor)->pluck('id')->all())
        ->toEqualCanonicalizing([
            $publicEveryone->id,
            $privateEveryone->id,
            $privateFollowers->id,
            $privateOnlyMe->id,
        ]);
});

it('defaults new bleeps to everyone for public profiles and followers for private profiles', function () {
    $publicAuthor = User::factory()->create();
    $privateAuthor = visibilityPrivateAuthor();

    $this->actingAs($publicAuthor)
        ->post('/bleeps', ['message' => 'Public default post'])
        ->assertRedirect('/');

    $this->actingAs($privateAuthor)
        ->post('/bleeps', ['message' => 'Private default post'])
        ->assertRedirect('/');

    $this->assertDatabaseHas('bleeps', [
        'user_id' => $publicAuthor->id,
        'message' => 'Public default post',
        'visibility' => BleepVisibility::Everyone->value,
    ]);

    $this->assertDatabaseHas('bleeps', [
        'user_id' => $privateAuthor->id,
        'message' => 'Private default post',
        'visibility' => BleepVisibility::Followers->value,
    ]);
});

it('stores chosen visibility and returns it in ajax card and data payloads', function () {
    $author = User::factory()->create();

    $response = $this->actingAs($author)
        ->postJson('/bleeps', [
            'message' => 'Followers only async post',
            'visibility' => BleepVisibility::Followers->value,
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    $bleepId = $response->json('bleep_id');

    expect($response->json('html'))
        ->toContain('data-bleep-visibility-badge')
        ->toContain('Followers only');

    $this->assertDatabaseHas('bleeps', [
        'id' => $bleepId,
        'visibility' => BleepVisibility::Followers->value,
    ]);

    $this->getJson("/bleeps/{$bleepId}/data")
        ->assertOk()
        ->assertJsonPath('visibility', BleepVisibility::Followers->value)
        ->assertJsonPath('visibility_label', 'Followers only')
        ->assertJsonPath('visibility_icon', 'users')
        ->assertJsonPath('author_is_private', false);
});

it('rejects invalid visibility values', function (string $value) {
    $author = User::factory()->create();

    $this->actingAs($author)
        ->postJson('/bleeps', [
            'message' => 'Invalid visibility post',
            'visibility' => $value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('visibility');
})->with([
    'unknown value' => ['friends'],
    'numeric' => ['1'],
]);

it('rejects everyone visibility from private profile authors', function () {
    $author = visibilityPrivateAuthor();

    $this->actingAs($author)
        ->postJson('/bleeps', [
            'message' => 'Private author public post',
            'visibility' => BleepVisibility::Everyone->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('visibility');

    $this->assertDatabaseMissing('bleeps', ['message' => 'Private author public post']);

    $this->actingAs($author)
        ->post('/bleeps', [
            'message' => 'Private author followers post',
            'visibility' => BleepVisibility::Followers->value,
        ])
        ->assertRedirect('/');

    $this->actingAs($author)
        ->post('/bleeps', [
            'message' => 'Private author only me post',
            'visibility' => BleepVisibility::OnlyMe->value,
        ])
        ->assertRedirect('/');

    $this->assertDatabaseHas('bleeps', [
        'message' => 'Private author followers post',
        'visibility' => BleepVisibility::Followers->value,
    ]);
    $this->assertDatabaseHas('bleeps', [
        'message' => 'Private author only me post',
        'visibility' => BleepVisibility::OnlyMe->value,
    ]);
});

it('updates visibility and normalises legacy everyone posts for private authors', function () {
    $author = visibilityPrivateAuthor();
    $bleep = Bleep::factory()->for($author)->create([
        'message' => 'Legacy public post',
        'visibility' => BleepVisibility::Everyone->value,
    ]);

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Legacy post edited',
        ])
        ->assertOk()
        ->assertJsonPath('bleep.visibility', BleepVisibility::Followers->value)
        ->assertJsonPath('bleep.visibility_label', 'Followers only')
        ->assertJsonPath('bleep.visibility_icon', 'users');

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::Followers);

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Now only me',
            'visibility' => BleepVisibility::OnlyMe->value,
        ])
        ->assertOk()
        ->assertJsonPath('bleep.visibility', BleepVisibility::OnlyMe->value)
        ->assertJsonPath('bleep.visibility_label', 'Only me')
        ->assertJsonPath('bleep.visibility_icon', 'lock');

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::OnlyMe);

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Try everyone',
            'visibility' => BleepVisibility::Everyone->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('visibility');

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::OnlyMe);
});

it('rejects invalid private visibility updates before changing media', function () {
    Storage::fake('public');

    $author = visibilityPrivateAuthor();
    $bleep = visibilityPost($author, BleepVisibility::Followers, 'Media protected post');
    $media = BleepMedia::create([
        'bleep_id' => $bleep->id,
        'path' => 'bleeps/protected.jpg',
        'type' => 'image',
        'original_name' => 'protected.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 123,
    ]);

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Should not be saved',
            'visibility' => BleepVisibility::Everyone->value,
            'remove_media_ids' => [$media->id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('visibility');

    expect($bleep->fresh()->message)->toBe('Media protected post')
        ->and($bleep->fresh()->visibility)->toBe(BleepVisibility::Followers)
        ->and($bleep->media()->whereKey($media->id)->exists())->toBeTrue();
});

it('lets public authors update visibility between all options', function () {
    $author = User::factory()->create();
    $bleep = visibilityPost($author, BleepVisibility::Everyone, 'Switchable post');

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Switchable post',
            'visibility' => BleepVisibility::Followers->value,
        ])
        ->assertOk()
        ->assertJsonPath('bleep.visibility', BleepVisibility::Followers->value);

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::Followers);

    $this->actingAs($author)
        ->putJson("/bleeps/{$bleep->id}/update", [
            'message' => 'Switchable post',
            'visibility' => BleepVisibility::Everyone->value,
        ])
        ->assertOk()
        ->assertJsonPath('bleep.visibility', BleepVisibility::Everyone->value);

    expect($bleep->fresh()->visibility)->toBe(BleepVisibility::Everyone);
});

it('shows profile-aware visibility options in the composer and edit modal', function () {
    $publicAuthor = User::factory()->create();
    $privateAuthor = visibilityPrivateAuthor();

    $publicHtml = $this->actingAs($publicAuthor)->get('/')->assertOk()->getContent();
    $publicComposer = visibilitySelectHtml($publicHtml, 'post-visibility');
    $publicEdit = visibilitySelectHtml($publicHtml, 'edit-visibility');

    expect($publicComposer)
        ->toContain('value="everyone"')
        ->toContain('value="followers"')
        ->toContain('value="only_me"')
        ->toContain('selected')
        ->and($publicComposer)->toMatch('/<option value="everyone"[^>]*selected/')
        ->and($publicEdit)->toContain('value="everyone"')
        ->toContain('value="followers"')
        ->toContain('value="only_me"');

    $privateHtml = $this->actingAs($privateAuthor)->get('/')->assertOk()->getContent();
    $privateComposer = visibilitySelectHtml($privateHtml, 'post-visibility');
    $privateEdit = visibilitySelectHtml($privateHtml, 'edit-visibility');

    expect($privateComposer)
        ->not->toContain('value="everyone"')
        ->toContain('value="followers"')
        ->toContain('value="only_me"')
        ->toMatch('/<option value="followers"[^>]*selected/')
        ->and($privateEdit)
        ->not->toContain('value="everyone"')
        ->toContain('value="followers"')
        ->toContain('value="only_me"');
});

it('shows a card visibility badge and edit data for restricted posts', function () {
    $author = User::factory()->create();
    $followersPost = visibilityPost($author, BleepVisibility::Followers, 'Badge followers post');
    $onlyMePost = visibilityPost($author, BleepVisibility::OnlyMe, 'Badge only me post');

    $html = $this->actingAs($author)->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('data-bleep-visibility-slot="'.$followersPost->id.'"')
        ->toContain('data-bleep-visibility-slot="'.$onlyMePost->id.'"')
        ->toContain('data-bleep-visibility-badge')
        ->toContain('Who can see this bleep: Followers only')
        ->toContain('Who can see this bleep: Only me')
        ->toContain('data-bleep-visibility="followers"')
        ->toContain('data-bleep-visibility="only_me"');
});

it('omits the card visibility badge for everyone posts', function () {
    $author = User::factory()->create();
    visibilityPost($author, BleepVisibility::Everyone, 'Open post');

    $this->actingAs($author)
        ->get('/')
        ->assertOk()
        ->assertSee('Open post')
        ->assertDontSee('data-bleep-visibility-badge', false);
});

it('filters restricted posts out of the feed in sql', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    $follower = User::factory()->create();
    $pendingRequester = User::factory()->create();

    visibilityPost($author, BleepVisibility::Everyone, 'Feed everyone post');
    visibilityPost($author, BleepVisibility::Followers, 'Feed followers post');
    visibilityPost($author, BleepVisibility::OnlyMe, 'Feed only me post');

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    FollowRequest::create([
        'requester_id' => $pendingRequester->id,
        'target_id' => $author->id,
        'status' => 'pending',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Feed everyone post')
        ->assertDontSee('Feed followers post')
        ->assertDontSee('Feed only me post');

    $this->actingAs($other)
        ->get('/')
        ->assertOk()
        ->assertSee('Feed everyone post')
        ->assertDontSee('Feed followers post');

    $this->actingAs($pendingRequester)
        ->get('/')
        ->assertOk()
        ->assertDontSee('Feed followers post');

    $this->actingAs($follower)
        ->get('/')
        ->assertOk()
        ->assertSee('Feed everyone post')
        ->assertSee('Feed followers post')
        ->assertDontSee('Feed only me post');

    $this->actingAs($author)
        ->get('/')
        ->assertOk()
        ->assertSee('Feed everyone post')
        ->assertSee('Feed followers post')
        ->assertSee('Feed only me post');
});

it('hides legacy everyone posts of private profiles from non-followers in the feed', function () {
    $author = visibilityPrivateAuthor();
    $follower = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    visibilityPost($author, BleepVisibility::Everyone, 'Private legacy feed post');

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Private legacy feed post');

    $this->actingAs($follower)
        ->get('/')
        ->assertOk()
        ->assertSee('Private legacy feed post');
});

it('filters restricted posts from profile lists and lazy fragments', function () {
    $author = User::factory()->create();
    $viewer = User::factory()->create();
    $follower = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    visibilityPost($author, BleepVisibility::Everyone, 'Profile everyone post');
    visibilityPost($author, BleepVisibility::Followers, 'Profile followers post');
    visibilityPost($author, BleepVisibility::OnlyMe, 'Profile only me post');

    $this->actingAs($viewer)
        ->get("/bleeper/{$author->username}")
        ->assertOk()
        ->assertSee('Profile everyone post')
        ->assertDontSee('Profile followers post')
        ->assertDontSee('Profile only me post');

    $viewerFragment = $this->actingAs($viewer)
        ->getJson("/users/{$author->username}/bleeps")
        ->assertOk()
        ->json('html');

    expect($viewerFragment)
        ->toContain('Profile everyone post')
        ->not->toContain('Profile followers post')
        ->not->toContain('Profile only me post');

    $this->actingAs($follower)
        ->get("/bleeper/{$author->username}")
        ->assertOk()
        ->assertSee('Profile everyone post')
        ->assertSee('Profile followers post')
        ->assertDontSee('Profile only me post');

    $this->actingAs($author)
        ->get("/bleeper/{$author->username}")
        ->assertOk()
        ->assertSee('Profile everyone post')
        ->assertSee('Profile followers post')
        ->assertSee('Profile only me post');
});

it('filters hidden original posts from profile repost lists', function () {
    $originalAuthor = User::factory()->create();
    $reposter = User::factory()->create();
    $viewer = User::factory()->create();

    $publicPost = visibilityPost($originalAuthor, BleepVisibility::Everyone, 'Reposted public post');
    $followersPost = visibilityPost($originalAuthor, BleepVisibility::Followers, 'Reposted followers post');
    $onlyMePost = visibilityPost($originalAuthor, BleepVisibility::OnlyMe, 'Reposted only me post');

    Repost::create(['user_id' => $reposter->id, 'bleep_id' => $publicPost->id]);
    Repost::create(['user_id' => $reposter->id, 'bleep_id' => $followersPost->id]);
    Repost::create(['user_id' => $reposter->id, 'bleep_id' => $onlyMePost->id]);

    $profileHtml = $this->actingAs($viewer)
        ->get("/bleeper/{$reposter->username}")
        ->assertOk()
        ->getContent();

    expect($profileHtml)
        ->toContain('Reposted public post')
        ->not->toContain('Reposted followers post')
        ->not->toContain('Reposted only me post');

    $fragment = $this->actingAs($viewer)
        ->getJson("/users/{$reposter->username}/reposts")
        ->assertOk()
        ->json('html');

    expect($fragment)
        ->toContain('Reposted public post')
        ->not->toContain('Reposted followers post')
        ->not->toContain('Reposted only me post');
});

it('blocks direct access and interactions for invisible posts', function () {
    $author = User::factory()->create();
    $follower = User::factory()->create();
    $other = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    $bleep = visibilityPost($author, BleepVisibility::Followers, 'Restricted interaction post');

    $this->actingAs($other)->get("/bleeps/{$bleep->id}")->assertNotFound();
    $this->actingAs($other)->getJson("/bleeps/{$bleep->id}/data")->assertNotFound();
    $this->actingAs($other)->getJson("/bleeps/comments/{$bleep->id}/comments")->assertNotFound();
    $this->actingAs($other)->postJson("/bleeps/{$bleep->id}/like")->assertNotFound();
    $this->actingAs($other)->postJson("/bleeps/{$bleep->id}/repost")->assertNotFound();
    $this->actingAs($other)->postJson("/bleeps/{$bleep->id}/share")->assertNotFound();
    $this->actingAs($other)->postJson("/bleeps/comments/{$bleep->id}/post", [
        'message' => 'Should not exist',
    ])->assertNotFound();
    $this->actingAs($other)->postJson(route('reports.store'), [
        'type' => 'bleep',
        'bleep_id' => $bleep->id,
        'category' => 'spam',
    ])->assertNotFound();

    $this->assertDatabaseCount('likes', 0);
    $this->assertDatabaseCount('reposts', 0);
    $this->assertDatabaseCount('shares', 0);
    $this->assertDatabaseCount('comments', 0);
    $this->assertDatabaseCount('reports', 0);

    $this->actingAs($follower)->get("/bleeps/{$bleep->id}")->assertOk();
    $this->actingAs($follower)->postJson("/bleeps/{$bleep->id}/like")->assertOk();
    $this->actingAs($follower)->postJson("/bleeps/{$bleep->id}/repost")->assertOk();
    $this->actingAs($follower)->postJson("/bleeps/{$bleep->id}/share")->assertOk();
    $this->actingAs($follower)->postJson("/bleeps/comments/{$bleep->id}/post", [
        'message' => 'Follower comment',
        'is_anonymous' => false,
    ])->assertSuccessful();

    $this->assertDatabaseCount('likes', 1);
    $this->assertDatabaseCount('reposts', 1);
    $this->assertDatabaseCount('shares', 1);
    $this->assertDatabaseCount('comments', 1);
});

it('makes comments inherit the visibility of their parent bleep', function () {
    $author = User::factory()->create();
    $follower = User::factory()->create();
    $other = User::factory()->create();

    Following::create([
        'follower_id' => $follower->id,
        'followed_id' => $author->id,
    ]);

    $bleep = visibilityPost($author, BleepVisibility::Followers, 'Comment parent post');
    $comment = Comments::factory()->create([
        'bleep_id' => $bleep->id,
        'user_id' => $author->id,
        'message' => 'Parent comment',
    ]);

    $this->actingAs($other)
        ->getJson("/bleeps/comments/{$comment->id}/replies")
        ->assertNotFound();
    $this->actingAs($other)
        ->postJson("/bleeps/comments/{$comment->id}/replies", ['message' => 'Hidden reply'])
        ->assertNotFound();
    $this->actingAs($other)
        ->postJson("/bleeps/comments/{$comment->id}/likes")
        ->assertNotFound();
    $this->actingAs($other)
        ->postJson("/bleeps/comments/{$comment->id}/report", ['reason' => 'spam'])
        ->assertNotFound();
    $this->actingAs($other)
        ->postJson("/bleeps/comments/{$comment->id}/update", ['message' => 'Hidden edit'])
        ->assertNotFound();
    $this->actingAs($other)
        ->deleteJson("/bleeps/comments/{$comment->id}/delete")
        ->assertNotFound();

    $this->assertDatabaseCount('comments_likes', 0);
    $this->assertDatabaseCount('reports', 0);

    $this->actingAs($follower)
        ->getJson("/bleeps/comments/{$comment->id}/replies")
        ->assertOk();
    $this->actingAs($follower)
        ->postJson("/bleeps/comments/{$comment->id}/likes")
        ->assertOk();
    $this->actingAs($follower)
        ->postJson("/bleeps/comments/{$comment->id}/replies", ['message' => 'Visible reply'])
        ->assertOk();
});
