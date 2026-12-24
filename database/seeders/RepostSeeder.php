<?php

namespace Database\Seeders;

use App\Models\Bleep;
use App\Models\Repost;
use App\Models\User;
use Illuminate\Database\Seeder;

class RepostSeeder extends Seeder
{
    /**
     * Repost some seeded bleeps from other users.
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
                ->take(random_int(1, min(3, $candidates->count())))
                ->each(function ($userId) use ($bleep, &$created): void {
                    $repost = Repost::firstOrCreate([
                        'bleep_id' => $bleep->id,
                        'user_id' => (int) $userId,
                    ]);

                    if ($repost->wasRecentlyCreated) {
                        $created++;
                    }
                });
        });

        $this->command->info("Created {$created} reposts.");
    }
}
