<?php

namespace Database\Seeders;

use App\Models\Bleep;
use App\Models\Share;
use App\Models\User;
use Illuminate\Database\Seeder;

class ShareSeeder extends Seeder
{
    /**
     * Create share links for seeded bleeps.
     */
    public function run(): void
    {
        $userIds = User::query()->pluck('id');

        if ($userIds->isEmpty()) {
            $this->command->warn('No users found. Please run UserSeeder first.');

            return;
        }

        $created = 0;

        Bleep::query()->select(['id'])->each(function (Bleep $bleep) use ($userIds, &$created): void {
            $userIds
                ->shuffle()
                ->take(random_int(0, 4))
                ->each(function ($userId) use ($bleep, &$created): void {
                    $share = Share::firstOrCreate(
                        [
                            'bleep_id' => $bleep->id,
                            'user_id' => (int) $userId,
                            'shared_on' => now()->subDays(random_int(0, 30))->toDateString(),
                            'session_key' => 'seed',
                        ],
                        [
                            'token' => Share::generateToken(),
                            'visits' => random_int(0, 50),
                        ],
                    );

                    if ($share->wasRecentlyCreated) {
                        $created++;
                    }
                });
        });

        $this->command->info("Created {$created} shares.");
    }
}
