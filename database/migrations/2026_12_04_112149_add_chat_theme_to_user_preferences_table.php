<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->json('chat_theme')->nullable()->after('audio_player_style');
            $table->unsignedTinyInteger('video_skip_seconds')->default(10)->after('chat_theme');
            $table->unsignedTinyInteger('video_hold_speed')->default(2)->after('video_skip_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->dropColumn(['chat_theme', 'video_skip_seconds', 'video_hold_speed']);
        });
    }
};
