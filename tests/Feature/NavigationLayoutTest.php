<?php

use App\Models\Bleep;
use App\Models\User;
use App\Models\UserPreferences;
use App\Services\System\SystemSettings;

it('renders the compact navbar hook and keeps notifications in the nav for signed-in users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertSee('id="app-navbar"', false)
        ->assertSee('id="center-panel"', false)
        ->assertSee('id="right-panel"', false)
        ->assertSee('id="left-panel"', false)
        ->assertSee('data-notifications-link', false)
        ->assertSee('nav-notification-unread-badge', false);
});

it('shows the admin announcement to guests without side panels', function () {
    $this->get('/')
        ->assertSuccessful()
        ->assertSee('data-announcement="admin"', false)
        ->assertDontSee('data-announcement="update"', false)
        ->assertDontSee('id="left-panel"', false)
        ->assertDontSee('aria-controls="left-panel-content"', false);
});

it('does not render the notifications side panel for guests', function () {
    $body = $this->get('/')->assertSuccessful()->getContent();

    expect($body)->not->toContain('id="right-panel"', false)
        ->and($body)->not->toContain('id="side-panels"', false)
        ->and($body)->not->toContain('aria-controls="right-panel-content"', false);
});

it('keeps the home links enabled and marked current on the home page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertSee('href="'.route('home').'"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('<a href="'.route('home').'" class="nav-link flex items-center gap-3 px-3 py-2 rounded-sm bg-primary text-primary-content" aria-current="page">', false);
});

it('links back to the home feed from the header on other pages', function () {
    $this->get('/login')
        ->assertSuccessful()
        ->assertSee('href="'.route('home').'"', false);
});

it('keeps the chat tab highlighted on chat sub pages', function () {
    config(['features.chat' => true]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/chat/1')
        ->assertSuccessful()
        ->assertSee('class="nav-link relative flex items-center gap-3 px-3 py-2 rounded-sm bg-primary text-primary-content" aria-current="page"', false);
});

it('keeps the home tab highlighted on a bleep page', function () {
    $user = User::factory()->create();
    $bleep = Bleep::factory()->create([
        'message' => 'Navigation highlight bleep',
        'is_anonymous' => false,
    ]);

    $this->actingAs($user)
        ->get(route('post', $bleep->id))
        ->assertSuccessful()
        ->assertSee('class="nav-link flex items-center gap-3 px-3 py-2 rounded-sm bg-primary text-primary-content" aria-current="page"', false);
});

it('offers guests a way into the public bulletin board', function () {
    $this->get('/login')
        ->assertSuccessful()
        ->assertSee(route('bulletin.index'), false)
        ->assertSee('Read the bulletin board');
});

it('renders exactly one bottom-right mobile menu button in the horizontal layout', function () {
    $user = User::factory()->create();

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect(substr_count($body, 'id="mobile-menu-btn"'))->toBe(1)
        ->and($body)->not->toContain('id="hor-mobile-menu-btn"')
        ->and($body)->not->toContain('id="compact-mobile-menu-btn"')
        ->and($body)->not->toContain('compact-nav__fab')
        ->and($body)->not->toContain('id="activity-drawer-open"')
        ->and($body)->toContain('data-nav-fab-position="bottom-right"')
        ->and($body)->toContain('nav-fab--bottom-right');
});

it('uses the floating menu button by default on phones', function () {
    $user = User::factory()->create();

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('data-nav-mobile-mode="fab"')
        ->and($body)->toContain('id="mobile-menu-btn"')
        ->and($body)->not->toContain('id="mobile-nav-strip"');
});

it('renders the bottom navigation bar when the member chooses it', function () {
    $user = User::factory()->create();
    $user->preferences()->create([
        ...UserPreferences::defaults(),
        'nav_mobile_mode' => 'bottom',
    ]);

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('data-nav-mobile-mode="bottom"')
        ->and($body)->toContain('id="mobile-nav-strip"')
        ->and($body)->toContain('mobile-nav-strip__profile')
        ->and($body)->not->toContain('id="mobile-strip-menu-btn"')
        ->and($body)->not->toContain('id="mobile-menu-btn"');
});

it('leaves the quick navigation strip off for guests', function () {
    $this->get('/login')
        ->assertSuccessful()
        ->assertDontSee('id="mobile-nav-strip"', false);
});

it('moves the mobile menu button and drawer to the chosen side', function () {
    $user = User::factory()->create();
    $user->preferences()->create([
        ...UserPreferences::defaults(),
        'nav_fab_position' => 'top-left',
    ]);

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('data-nav-fab-position="top-left"')
        ->and($body)->toContain('nav-fab--top-left')
        ->and($body)->toContain('data-side="left"')
        ->and($body)->toContain('-translate-x-full');
});

it('opens the mobile drawer from the right when the button is on the right', function () {
    $user = User::factory()->create();
    $user->preferences()->create([
        ...UserPreferences::defaults(),
        'nav_fab_position' => 'bottom-right',
    ]);

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('data-side="right"')
        ->and($body)->toContain('right-0')
        ->and($body)->toContain('translate-x-full');
});

it('keeps the only mobile menu button in place for the vertical layout', function () {
    $user = User::factory()->create();
    $user->preferences()->create([
        ...UserPreferences::defaults(),
        'nav_layout' => 'vertical',
    ]);

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect(substr_count($body, 'id="mobile-menu-btn"'))->toBe(1)
        ->and($body)->not->toContain('id="hor-mobile-menu-btn"')
        ->and($body)->not->toContain('compact-nav__fab')
        ->and($body)->toContain('w-58')
        ->and($body)->toContain('xl:pr-58')
        ->and($body)->toContain('xl:col-start-2')
        ->and($body)->not->toContain('lg:col-start-4');
});

it('keeps the three-column grid for the horizontal layout', function () {
    $user = User::factory()->create();

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('lg:grid-cols-12')
        ->and($body)->not->toContain('xl:pr-58')
        ->and($body)->toContain('lg:col-span-6 lg:col-start-4 lg:row-start-1')
        ->and($body)->toContain('lg:col-span-3 lg:col-start-1 lg:row-start-1');
});

it('puts the signed-in announcement in the home right panel', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Banner belongs to the side panel.',
    ]);

    $user = User::factory()->create();

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    $panel = strpos($body, 'id="right-panel"');
    $banner = strpos($body, 'data-announcement="admin"');

    expect(substr_count($body, 'data-announcement="admin"'))->toBe(1)
        ->and($panel)->not->toBeFalse()
        ->and($banner)->not->toBeFalse()
        ->and($banner)->toBeGreaterThan($panel)
        ->and($body)->toContain('id="left-panel"');
});

it('hides the announcement and side panels on phones', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Desktop-only notice.',
    ]);

    $user = User::factory()->create();

    $body = $this->actingAs($user)->get('/')->assertSuccessful()->getContent();

    // The panels stay in the DOM for the desktop columns, but start hidden
    // below `lg` so phones get the feed straight away.
    expect($body)->toContain('hidden lg:block order-1 lg:order-1')
        ->and($body)->toContain('hidden lg:block order-3 lg:order-3');
});

it('hides the guest announcement strip on phones', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Mobile guests skip this.',
    ]);

    $this->get('/')
        ->assertSuccessful()
        ->assertSee('mb-3 hidden lg:block', false)
        ->assertSee('Mobile guests skip this.');
});

it('centers the guest feed without side columns', function () {
    $body = $this->get('/')->assertSuccessful()->getContent();

    expect($body)->toContain('mx-auto mt-7 w-full max-w-160')
        ->and($body)->not->toContain('lg:col-span-6 lg:col-start-4 lg:row-start-1')
        ->and($body)->not->toContain('id="right-panel"', false);
});

it('puts the guest announcement in the right rail at xl', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Right rail notice.',
    ]);

    $body = $this->get('/')->assertSuccessful()->getContent();

    // The banner is a direct grid child: above the feed below xl, and in the
    // third column beside the centered feed on wider screens.
    expect($body)
        ->toContain('order-first mb-3 hidden lg:block xl:order-none xl:col-start-3 xl:row-start-1')
        ->and(substr_count($body, 'data-announcement="admin"'))->toBe(1);

    $center = strpos($body, 'id="center-panel"');
    $banner = strpos($body, 'data-announcement="admin"');

    expect($banner)->not->toBeFalse()
        ->and($center)->not->toBeFalse()
        ->and($banner)->toBeGreaterThan($center);

    SystemSettings::update(['announcement_enabled' => false]);
});

it('shows the admin announcement to guests and removes it when disabled', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Chat is offline while we move hosts.',
    ]);

    $body = $this->get('/')
        ->assertSuccessful()
        ->assertSee('Chat is offline while we move hosts.')
        ->assertSee('data-announcement="admin"', false)
        ->getContent();

    // Guests have no side panel, so the banner sits above the feed instead.
    $center = strpos($body, 'id="center-panel"');
    $banner = strpos($body, 'data-announcement="admin"');

    expect($center)->not->toBeFalse()
        ->and($banner)->not->toBeFalse()
        ->and($banner)->toBeGreaterThan($center);

    SystemSettings::update(['announcement_enabled' => false]);

    $this->get('/')
        ->assertSuccessful()
        ->assertDontSee('Chat is offline while we move hosts.')
        ->assertDontSee('data-announcement="admin"', false);
});

it('shows the admin announcement on signed-in pages too', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_level' => 'info',
        'announcement_message' => 'Scheduled maintenance tonight.',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertSee('Scheduled maintenance tonight.')
        ->assertSee('alert-info', false);
});

it('hides a dismissed announcement before it paints', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Read this before it vanishes.',
    ]);

    $body = $this->get('/')->assertSuccessful()->getContent();

    $guard = strpos($body, 'announcement-dismissed-');
    $banner = strpos($body, 'data-announcement="admin"');

    expect($guard)->not->toBeFalse()
        ->and($banner)->not->toBeFalse()
        ->and($guard)->toBeLessThan($banner)
        ->and($body)->toContain('bleep.announcement.')
        ->and($body)->toContain('data-announcement-key="admin-'.md5('Read this before it vanishes.').'"', false);
});

it('gives chat the whole viewport and keeps a menu button on the chat list', function () {
    $user = User::factory()->create();

    $list = $this->actingAs($user)
        ->get(route('messages'))
        ->assertSuccessful()
        ->getContent();

    expect($list)->toContain('data-chat-page="1"')
        ->and($list)->toContain('data-chat-view="nav"')
        ->and($list)->toContain('data-home-url="'.route('home').'"')
        ->and($list)->toContain('id="mobile-menu-btn"')
        ->and($list)->toContain('id="hor-mobile-drawer"')
        ->and($list)->not->toContain('id="mobile-nav-strip"');

    $conversation = $this->actingAs($user)
        ->get(route('chat.conversation', 1))
        ->assertSuccessful()
        ->getContent();

    expect($conversation)->toContain('data-chat-page="1"')
        ->and($conversation)->toContain('data-chat-view="chat"')
        // The header's back button replaces the FAB; CSS hides it in a chat.
        ->and($conversation)->toContain('id="mobile-menu-btn"')
        ->and($conversation)->not->toContain('id="mobile-nav-strip"');
});

it('sizes the chat main container without clipping it', function () {
    $user = User::factory()->create();

    $body = $this->actingAs($user)
        ->get(route('messages'))
        ->assertSuccessful()
        ->getContent();

    expect($body)->toContain('<main class="flex-1 w-full min-h-0 p-0">')
        ->and($body)->not->toContain('overflow-hidden p-0');
});

it('keeps announcements off the chat surface', function () {
    SystemSettings::update([
        'announcement_enabled' => true,
        'announcement_message' => 'Hosting notice for every page.',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('messages'))
        ->assertSuccessful()
        ->assertDontSee('Hosting notice for every page.')
        ->assertDontSee('data-announcement="admin"', false);

    $this->get('/')
        ->assertSuccessful()
        ->assertSee('Hosting notice for every page.');
});

it('hides the chat navigation when the server has no realtime transport', function () {
    config(['features.chat' => true, 'broadcasting.default' => 'null']);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertDontSee('data-nav-chat-badge', false)
        ->assertDontSee('href="'.route('messages').'"', false);
});

it('moves notifications into the mobile slide-over menu', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertSee('id="hor-mobile-drawer"', false)
        ->assertSee('id="mobile-menu-btn"', false)
        ->assertSee('href="'.route('notifications.index').'"', false)
        ->assertSee('nav-notification-unread-badge', false);
});

it('hides the chat navigation when the feature is disabled', function () {
    config(['features.chat' => false]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertDontSee('data-nav-chat-badge', false)
        ->assertDontSee('href="'.route('messages').'"', false)
        ->assertSee('href="'.route('social.people').'"', false);
});

it('shows the chat navigation when the feature is enabled', function () {
    config(['features.chat' => true]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertSuccessful()
        ->assertSee('data-nav-chat-badge', false);
});
