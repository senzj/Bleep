<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('type', 20)->default('user')->after('sender_id');
            $table->string('system_event', 40)->nullable()->after('type');
            $table->json('system_meta')->nullable()->after('system_event');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['type', 'system_event', 'system_meta']);
        });
    }
};
