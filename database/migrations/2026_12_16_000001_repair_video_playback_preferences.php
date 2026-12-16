<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->boolean('remember_media_position')->default(true)->change();
            $table->decimal('video_hold_speed', 3, 1)->default(4)->change();
        });

        DB::table('user_preferences')->update(['remember_media_position' => true]);

        // The old default capped fast-forward at 2x. Existing rows that kept
        // that default move to the new 4x default; explicit 3x stays as-is.
        DB::table('user_preferences')
            ->where('video_hold_speed', 2)
            ->update(['video_hold_speed' => 4]);
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->boolean('remember_media_position')->default(false)->change();
            $table->unsignedTinyInteger('video_hold_speed')->default(2)->change();
        });
    }
};
