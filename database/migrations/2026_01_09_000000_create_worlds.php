<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worlds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            // Steht nach dem Anlegen fest, siehe App\Models\World
            $table->decimal('speed', 8, 2);
            // Wie schnell verlassene Dörfer wachsen, 0 = gar nicht
            $table->decimal('abandoned_speed', 8, 2)->default(1);
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        // Alles Bisherige gehört zur ersten Welt, mit dem Tempo aus der .env.
        $first = DB::table('worlds')->insertGetId([
            'name' => 'Welt 1', 'speed' => config('game.world.speed'), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('world_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('world_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Der Anfängerschutz gilt in jeder Welt für sich
            $table->timestamp('protected_until')->nullable();
            $table->timestamp('joined_at')->useCurrent();

            $table->unique(['user_id', 'world_id']);
        });
        DB::table('world_players')->insertUsing(
            ['world_id', 'user_id', 'protected_until'],
            DB::table('users')->whereExists(fn ($query) => $query->from('villages')->whereColumn('villages.user_id', 'users.id'))
                ->selectRaw('?, id, protected_until', [$first]),
        );
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('protected_until'));

        foreach (['villages', 'tribes', 'tribe_members', 'reports'] as $name) {
            // Erst mit Vorgabe anlegen, damit vorhandene Zeilen eine Welt bekommen.
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('world_id')->default($first)->after('id'));
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('world_id')->default(null)->change();
                $table->foreign('world_id')->references('id')->on('worlds')->cascadeOnDelete();
            });
        }

        Schema::table('villages', function (Blueprint $table) {
            $table->unique(['world_id', 'x', 'y']);
            $table->dropUnique(['x', 'y']);
            // Letzter Ausbau eines verlassenen Dorfs
            $table->dateTime('grown_at')->nullable();
            $table->index(['world_id', 'user_id', 'grown_at']);
        });
        // Zufällig verteilen, damit nicht alle Dörfer gleichzeitig wachsen.
        DB::table('villages')->whereNull('user_id')->update([
            'grown_at' => DB::raw('utc_timestamp() - interval floor(rand() * '.(int) (config('game.world.abandoned.growth.hours') * 3600 / config('game.world.speed')).') second'),
        ]);

        Schema::table('tribes', function (Blueprint $table) {
            $table->unique(['world_id', 'name']);
            $table->unique(['world_id', 'tag']);
            $table->dropUnique(['name']);
            $table->dropUnique(['tag']);
        });
        Schema::table('tribe_members', function (Blueprint $table) {
            // Eindeutig: Jeder gehört je Welt höchstens einem Stamm an.
            $table->unique(['user_id', 'world_id']);
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Mehrere Welten lassen sich nicht wieder zu einer machen. Spiele stattdessen eine Sicherung ein.');
    }
};
