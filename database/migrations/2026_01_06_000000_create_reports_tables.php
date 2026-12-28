<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            // Momentaufnahme mit Namen, unabhängig von späteren Änderungen
            $table->json('data');
            $table->dateTime('occurred_at', 3)->index();
        });

        Schema::create('report_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('perspective', 10);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('deleted_at')->nullable();

            $table->unique(['report_id', 'user_id']);
            $table->index(['user_id', 'deleted_at', 'read_at']);
        });

        Schema::table('movements', function (Blueprint $table) {
            // Besitzer des Ziels beim Abmarsch, ohne Fremdschlüssel: nur zum Vergleich
            $table->unsignedBigInteger('target_user_id')->nullable()->after('target_village_id');
        });
        DB::statement('update movements m join villages v on v.id = m.target_village_id set m.target_user_id = v.user_id');
    }

    public function down(): void
    {
        Schema::table('movements', fn (Blueprint $table) => $table->dropColumn('target_user_id'));
        Schema::dropIfExists('report_recipients');
        Schema::dropIfExists('reports');
    }
};
