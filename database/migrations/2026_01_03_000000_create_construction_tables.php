<?php

use App\Game\Construction;
use App\Models\Village;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('build_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            $table->string('building', 20);
            $table->unsignedTinyInteger('target_level');
            // Bezahlte Kosten in ganzen Einheiten, für die Erstattung
            $table->unsignedInteger('wood');
            $table->unsignedInteger('clay');
            $table->unsignedInteger('iron');
            $table->dateTime('starts_at', 3);
            $table->dateTime('finishes_at', 3);
            $table->string('status', 10);
            $table->timestamps(3);

            $table->index(['village_id', 'status']);
        });

        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->unsignedBigInteger('reference_id');
            $table->dateTime('due_at', 3);
            $table->string('status', 10);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->dateTime('processed_at', 3)->nullable();

            $table->index(['status', 'due_at', 'id']);
            $table->index(['type', 'reference_id']);
        });

        // Dörfer aus Meilenstein 2 haben noch keine Punkte.
        Village::with('buildings')->each(function (Village $village): void {
            DB::table('villages')->where('id', $village->id)
                ->update(['points' => app(Construction::class)->points($village->levels())]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_events');
        Schema::dropIfExists('build_orders');
    }
};
