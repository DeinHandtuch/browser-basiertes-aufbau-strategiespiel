<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wer eine Welt nach der Niederlage verlässt, zählt dort nicht mehr mit.
        Schema::table('world_players', fn (Blueprint $table) => $table->timestamp('left_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('world_players', fn (Blueprint $table) => $table->dropColumn('left_at'));
    }
};
