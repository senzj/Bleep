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
        Schema::table('bleeps', function (Blueprint $table) {
            // MySQL TEXT caps at 64 KB, which a 50,000 character bleep can
            // exceed once the text contains multi-byte characters.
            $table->mediumText('message')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bleeps', function (Blueprint $table) {
            $table->text('message')->nullable()->change();
        });
    }
};
