<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->json('shared_theme')->nullable()->after('chat_bg');
            $table->foreignId('shared_theme_set_by')->nullable()->after('shared_theme')->constrained('users')->nullOnDelete();
            $table->timestamp('shared_theme_set_at')->nullable()->after('shared_theme_set_by');
            $table->string('avatar_path')->nullable()->after('shared_theme_set_at');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shared_theme_set_by');
            $table->dropColumn(['shared_theme', 'shared_theme_set_at', 'avatar_path']);
        });
    }
};
