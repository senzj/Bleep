<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('message_media', function (Blueprint $table) {
            // Title/artist/album and friends are read in the browser and sent
            // with the upload so the player can show them without a second
            // round-trip. The hash lets an identical file reuse the stored copy.
            $table->json('media_metadata')->nullable()->after('media_duration');
            $table->string('content_hash', 64)->nullable()->after('media_metadata')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('message_media', function (Blueprint $table) {
            $table->dropIndex(['content_hash']);
            $table->dropColumn(['media_metadata', 'content_hash']);
        });
    }
};
