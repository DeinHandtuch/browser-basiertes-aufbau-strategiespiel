<?php

use App\Game\Construction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worlds', function (Blueprint $table) {
            // Lauftempo der Truppen, unabhängig von speed
            $table->decimal('troop_speed', 8, 2)->default(1)->after('speed');
            // So viel Zustimmung kommt je Stunde zurück, 0 = gar keine
            $table->decimal('loyalty_per_hour', 8, 2)->default(1)->after('troop_speed');
        });
        // Bestehende Welten laufen genau wie bisher weiter.
        DB::table('worlds')->update([
            'troop_speed' => DB::raw('speed'),
            'loyalty_per_hour' => DB::raw('speed * '.(float) config('game.combat.loyalty.regeneration_per_hour')),
        ]);

        // Die Punkte zählen jetzt anders, also für alle Dörfer neu rechnen.
        $construction = app(Construction::class);
        DB::table('villages')->select('id')->chunkById(500, function (Collection $villages) use ($construction): void {
            $levels = DB::table('village_buildings')->whereIn('village_id', $villages->pluck('id'))->get()->groupBy('village_id');
            foreach ($levels as $id => $rows) {
                DB::table('villages')->where('id', $id)->update(['points' => $construction->points($rows->pluck('level', 'building')->all())]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('worlds', fn (Blueprint $table) => $table->dropColumn(['troop_speed', 'loyalty_per_hour']));
    }
};
