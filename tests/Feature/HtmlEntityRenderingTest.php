<?php

use App\Models\Bleep;
use App\Models\User;

it('renders apostrophes in deferred NSFW bleep messages without double escaping', function () {
    Bleep::factory()->nsfw()->create([
        'message' => "I DON'T KNOW WHAT TO DO! I DON'T",
        'is_anonymous' => false,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('data-bleep-message="I DON&#039;T KNOW WHAT TO DO! I DON&#039;T"', false)
        ->assertDontSee('I DON&amp;#039;T KNOW WHAT TO DO!', false);
});

it('renders apostrophes in admin user edit data without double escaping', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    User::factory()->create([
        'username' => "o'brien",
        'email' => "o'brien@example.com",
        'is_banned' => true,
        'ban_reason' => "Don't spam",
    ]);

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertSee('data-username="o&#039;brien"', false)
        ->assertSee('data-email="o&#039;brien@example.com"', false)
        ->assertSee('data-ban-reason="Don&#039;t spam"', false)
        ->assertDontSee('&amp;#039;', false);
});
