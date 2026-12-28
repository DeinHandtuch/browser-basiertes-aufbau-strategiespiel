<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Im Klartext für die Verwaltung. Leer bei Einträgen von vor dieser Änderung.
        Schema::table('player_logins', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->index();
            $table->string('agent', 500)->nullable();
            $table->dateTime('seen_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('player_logins', fn (Blueprint $table) => $table->dropColumn(['ip', 'agent', 'seen_at']));
    }
};
