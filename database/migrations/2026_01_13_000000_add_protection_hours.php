<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Echte Stunden, unabhängig vom Tempo. 0 = kein Anfängerschutz.
        Schema::table('worlds', fn (Blueprint $table) => $table->decimal('protection_hours', 8, 2)->default(72)->after('loyalty_per_hour'));
        // Bestehende Welten behalten die Dauer, die bisher galt.
        DB::table('worlds')->update(['protection_hours' => DB::raw((float) config('game.world.protection_hours').' / speed')]);
    }

    public function down(): void
    {
        Schema::table('worlds', fn (Blueprint $table) => $table->dropColumn('protection_hours'));
    }
};
