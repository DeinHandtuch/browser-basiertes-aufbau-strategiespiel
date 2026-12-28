<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('village_units', function (Blueprint $table) {
            $table->id();
            // Standort und Heimat. Bei Unterstützung sind sie verschieden.
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_village_id')->constrained('villages')->cascadeOnDelete();
            $table->string('unit', 20);
            $table->unsignedInteger('amount');

            $table->unique(['village_id', 'home_village_id', 'unit']);
        });

        Schema::create('recruitment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            $table->string('unit', 20);
            $table->unsignedInteger('amount');
            $table->unsignedInteger('completed')->default(0);
            $table->unsignedBigInteger('ms_per_unit');
            $table->dateTime('starts_at', 3);
            $table->dateTime('finishes_at', 3);
            $table->string('status', 10);
            $table->timestamps(3);

            $table->index(['village_id', 'status']);
        });

        Schema::create('movements', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);
            $table->foreignId('home_village_id')->constrained('villages')->cascadeOnDelete();
            $table->foreignId('origin_village_id')->constrained('villages')->cascadeOnDelete();
            $table->foreignId('target_village_id')->constrained('villages')->cascadeOnDelete();
            // Beute in ganzen Einheiten
            $table->unsignedInteger('wood')->default(0);
            $table->unsignedInteger('clay')->default(0);
            $table->unsignedInteger('iron')->default(0);
            $table->dateTime('departs_at', 3);
            $table->dateTime('arrives_at', 3);
            $table->string('status', 10);
            $table->timestamps(3);

            $table->index(['home_village_id', 'status']);
            $table->index(['target_village_id', 'status']);
        });

        Schema::create('movement_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movement_id')->constrained()->cascadeOnDelete();
            $table->string('unit', 20);
            $table->unsignedInteger('amount');

            $table->unique(['movement_id', 'unit']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movement_units');
        Schema::dropIfExists('movements');
        Schema::dropIfExists('recruitment_orders');
        Schema::dropIfExists('village_units');
    }
};
