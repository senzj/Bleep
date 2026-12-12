<?php

namespace Database\Seeders;

use App\Models\Bleep;
use App\Models\Likes;
use App\Models\User;
use Illuminate\Database\Seeder;

class LikeSeeder extends Seeder
{
    /**
     * Give seeded bleeps a believable number of likes.
     */
    public function run(): void
    {
        $userIds = User::query()->pluck('id');

        if ($userIds->isEmpty()) {
            $this->command->warn('No users found. Please run UserSeeder first.');

            return;
        }

        $created = 0;

        Bleep::query()->select(['id', 'user_id'])->each(function (Bleep $bleep) use ($userIds, &$created): void {
            $candidates = $userIds->reject(fn ($id) => (int) $id === (int) $bleep->user_id);

            if ($candidates->isEmpty()) {
                return;
            }

            $candidates
                ->shuffle()
                ->take(random_int(1, min(6, $candidates->count())))
                ->each(function ($userId) use ($bleep, &$created): void {
                    $like = Likes::firstOrCreate([
                        'user_id' => (int) $userId,
                        'bleep_id' => $bleep->id,
                    ]);

                    if ($like->wasRecentlyCreated) {
                        $created++;
                    }
                });
        });

        $this->command->info("Created {$created} likes.");
    }
}
