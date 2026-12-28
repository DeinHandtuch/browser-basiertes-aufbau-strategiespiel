<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worlds', function (Blueprint $table) {
            $table->unsignedSmallInteger('abandoned_per_player')->default(3)->after('abandoned_speed');
            // null = unbegrenzt
            $table->unsignedInteger('max_players')->nullable()->after('is_open');
        });
        DB::table('worlds')->update(['abandoned_per_player' => (int) config('game.world.abandoned.per_player')]);

        Schema::table('world_players', fn (Blueprint $table) => $table->text('description')->nullable());

        // Eigene Tabelle, damit das Bild nicht bei jeder Abfrage mitgeladen wird.
        // In der Datenbank, damit es in jeder Sicherung steckt.
        Schema::create('profile_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('world_player_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mime', 20);
            $table->char('version', 16);
            $table->binary('data');
        });
        DB::statement('alter table profile_images modify data mediumblob not null');
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_images');
        Schema::table('world_players', fn (Blueprint $table) => $table->dropColumn('description'));
        Schema::table('worlds', fn (Blueprint $table) => $table->dropColumn(['abandoned_per_player', 'max_players']));
    }
};
