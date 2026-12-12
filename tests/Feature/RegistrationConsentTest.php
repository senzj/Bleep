<?php

use App\Models\User;

function registrationPayload(array $overrides = []): array
{
    return [
        'display_name' => 'Consent Tester',
        'username' => 'consent_tester',
        'email' => 'consent@example.com',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'timezone' => 'UTC',
        'accept_terms' => '1',
        'accept_privacy' => '1',
        'accept_cookies' => '1',
        'confirm_age' => '1',
        ...$overrides,
    ];
}

it('blocks registration until every policy consent is accepted', function (string $field) {
    $response = $this->post('/register', registrationPayload([$field => null]));

    $response->assertSessionHasErrors($field);
    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['username' => 'consent_tester']);
})->with([
    'terms' => 'accept_terms',
    'privacy' => 'accept_privacy',
    'cookies' => 'accept_cookies',
    'age' => 'confirm_age',
]);

it('stores consent timestamps when registration succeeds', function () {
    $this->post('/register', registrationPayload())
        ->assertRedirect('/login');

    $user = User::where('username', 'consent_tester')->firstOrFail();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->privacy_accepted_at)->not->toBeNull()
        ->and($user->cookies_accepted_at)->not->toBeNull()
        ->and($user->age_confirmed_at)->not->toBeNull();
});

it('records consent timestamps when an existing account accepts them at sign-in', function () {
    $user = User::factory()->create([
        'username' => 'existing_user',
        'password' => 'Password1!',
        'terms_accepted_at' => null,
        'privacy_accepted_at' => null,
        'cookies_accepted_at' => null,
        'age_confirmed_at' => null,
    ]);

    $this->post('/login', [
        'username' => $user->username,
        'password' => 'Password1!',
        'accept_terms' => '1',
        'accept_privacy' => '1',
        'accept_cookies' => '1',
        'confirm_age' => '1',
    ])->assertRedirect('/');

    $user->refresh();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->age_confirmed_at)->not->toBeNull();
});

it('merges remember me and policy consent into one checked checkbox at sign-in', function () {
    $body = $this->get(route('login'))->assertOk()->getContent();

    expect($body)->toContain('name="remember"')
        ->and($body)->toContain('checked')
        ->and($body)->not->toContain('name="accept_terms"')
        ->and($body)->not->toContain('name="accept_privacy"')
        ->and($body)->not->toContain('name="accept_cookies"')
        ->and($body)->not->toContain('name="confirm_age"')
        ->and($body)->toContain('Keep me signed in');
});

it('keeps the sign-in checkbox label short so it cannot overflow on mobile', function () {
    $body = $this->get(route('login'))->assertOk()->getContent();

    expect($body)
        ->toContain('Keep me signed in')
        ->toContain('min-w-0')
        ->toContain('break-words')
        ->not->toContain('Keep me signed in and accept the');
});

it('records consent timestamps when the merged sign-in checkbox is checked', function () {
    $user = User::factory()->create([
        'username' => 'merged_consent',
        'password' => 'Password1!',
        'terms_accepted_at' => null,
        'privacy_accepted_at' => null,
        'cookies_accepted_at' => null,
        'age_confirmed_at' => null,
    ]);

    $this->post('/login', [
        'username' => $user->username,
        'password' => 'Password1!',
        'remember' => '1',
    ])->assertRedirect('/');

    $user->refresh();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->privacy_accepted_at)->not->toBeNull()
        ->and($user->cookies_accepted_at)->not->toBeNull()
        ->and($user->age_confirmed_at)->not->toBeNull();
});

it('shows each policy in a scroll-gated modal on the sign-up page', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('id="policy-modal"', false)
        ->assertSee('data-policy-panel="terms"', false)
        ->assertSee('data-policy-panel="privacy"', false)
        ->assertSee('data-policy-panel="cookies"', false)
        ->assertSee('data-policy-accept', false)
        ->assertSee('data-policy-open="terms"', false)
        ->assertSee('data-policy-open="privacy"', false)
        ->assertSee('data-policy-open="cookies"', false)
        ->assertSee('disabled', false);
});

it('serves the legal documents', function (string $route) {
    $this->get(route($route))
        ->assertSuccessful()
        ->assertSee('Bleep');
})->with([
    'terms' => 'legal.terms',
    'privacy' => 'legal.privacy',
    'cookies' => 'legal.cookies',
]);
