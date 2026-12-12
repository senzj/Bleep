<?php

use App\Models\Bleep;
use App\Models\BleepViews;
use App\Models\Likes;
use App\Models\Repost;
use App\Models\Share;
use App\Models\User;
use Database\Seeders\LikeSeeder;
use Database\Seeders\RepostSeeder;
use Database\Seeders\ShareSeeder;
use Database\Seeders\ViewSeeder;

beforeEach(function () {
    $authors = User::factory()->count(2)->create();

    Bleep::factory()->count(3)->create([
        'user_id' => $authors->first()->id,
        'is_anonymous' => false,
    ]);

    User::factory()->count(3)->create();
});

it('seeds likes from users other than the author', function () {
    $this->seed(LikeSeeder::class);

    expect(Likes::count())->toBeGreaterThan(0);

    foreach (Likes::with('bleep')->get() as $like) {
        expect($like->user_id)->not->toBe($like->bleep->user_id);
    }
});

it('seeds share links with unique tokens', function () {
    $this->seed(ShareSeeder::class);

    $shares = Share::all();

    expect($shares->count())->toBeGreaterThan(0)
        ->and($shares->pluck('token')->unique())->toHaveCount($shares->count())
        ->and($shares->every(fn (Share $share) => strlen($share->token) === 8))->toBeTrue();
});

it('seeds views from users other than the author', function () {
    $this->seed(ViewSeeder::class);

    expect(BleepViews::count())->toBeGreaterThan(0);

    foreach (BleepViews::with('bleep')->get() as $view) {
        expect($view->user_id)->not->toBe($view->bleep->user_id);
    }
});

it('seeds reposts from users other than the author', function () {
    $this->seed(RepostSeeder::class);

    expect(Repost::count())->toBeGreaterThan(0);

    foreach (Repost::with('bleep')->get() as $repost) {
        expect($repost->user_id)->not->toBe($repost->bleep->user_id);
    }
});

it('is safe to run the engagement seeders twice', function () {
    $this->seed(LikeSeeder::class);
    $this->seed(LikeSeeder::class);

    $this->seed(ShareSeeder::class);
    $this->seed(ShareSeeder::class);

    $this->seed(ViewSeeder::class);
    $this->seed(ViewSeeder::class);

    $this->seed(RepostSeeder::class);
    $this->seed(RepostSeeder::class);

    expect(Likes::count())->toBeGreaterThan(0)
        ->and(BleepViews::count())->toBeGreaterThan(0)
        ->and(Repost::count())->toBeGreaterThan(0);
});
