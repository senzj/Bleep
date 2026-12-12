<?php

namespace Database\Seeders;

use App\Models\Bleep;
use App\Models\BleepViews;
use App\Models\User;
use Illuminate\Database\Seeder;

class ViewSeeder extends Seeder
{
    /**
     * Record views so the seeded feed has realistic analytics.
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
                ->take(random_int(1, min(10, $candidates->count())))
                ->each(function ($userId) use ($bleep, &$created): void {
                    $view = BleepViews::firstOrCreate(
                        [
                            'bleep_id' => $bleep->id,
                            'user_id' => (int) $userId,
                        ],
                        [
                            'viewed_at' => now()->subMinutes(random_int(1, 60 * 24 * 30)),
                        ],
                    );

                    if ($view->wasRecentlyCreated) {
                        $created++;
                    }
                });
        });

        $this->command->info("Created {$created} views.");
    }
}
