<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vorhandene Welten laufen ohne Ziel weiter, bis ein Admin eines setzt.
        Schema::table('worlds', function (Blueprint $table) {
            $table->string('goal', 10)->default('none');
            // Herrschaft: Anteil der Spielerdörfer, Haltezeit in echten Stunden, ab wann und ab wie vielen Dörfern sie zählt
            $table->unsignedTinyInteger('goal_percent')->nullable();
            $table->decimal('goal_hold_hours', 8, 2)->nullable();
            $table->dateTime('goal_starts_at')->nullable();
            $table->unsignedInteger('goal_min_villages')->nullable();
            // Zeitrunde: "player" oder "tribe" und das Ende
            $table->string('goal_winner', 10)->nullable();
            $table->dateTime('goal_ends_at')->nullable();
            // Wer gerade die Herrschaft hält: je nach Ziel ein Spieler oder ein Stamm
            $table->unsignedBigInteger('leader_id')->nullable();
            $table->dateTime('leader_since', 3)->nullable();
            $table->decimal('leader_share', 4, 1)->nullable();
            // Danach steht die Welt still
            $table->dateTime('finished_at', 3)->nullable();
        });

        // Ruhmeshalle, bleibt auch nach dem Löschen der Welt
        Schema::create('victories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('world_id')->nullable()->constrained()->nullOnDelete();
            $table->string('world_name', 30);
            $table->string('goal', 10);
            // Bei einem Spieler steht hier kein Name, er verschwindet mit dem Konto
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tribe_name', 30)->nullable();
            $table->string('tribe_tag', 6)->nullable();
            $table->unsignedInteger('villages');
            $table->unsignedBigInteger('points');
            $table->dateTime('won_at');
        });
        Schema::create('victory_user', function (Blueprint $table) {
            $table->foreignId('victory_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'victory_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('victory_user');
        Schema::dropIfExists('victories');
        Schema::table('worlds', fn (Blueprint $table) => $table->dropColumn([
            'goal', 'goal_percent', 'goal_hold_hours', 'goal_starts_at', 'goal_min_villages', 'goal_winner', 'goal_ends_at',
            'leader_id', 'leader_since', 'leader_share', 'finished_at',
        ]));
    }
};
