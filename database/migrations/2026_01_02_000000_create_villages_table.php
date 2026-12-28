<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('villages', function (Blueprint $table) {
            $table->id();
            // Leer = verlassenes Dorf
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('x');
            $table->unsignedSmallInteger('y');
            // Rohstoffe in Tausendsteln, gültig zum Zeitpunkt resources_at
            $table->unsignedBigInteger('wood');
            $table->unsignedBigInteger('clay');
            $table->unsignedBigInteger('iron');
            $table->dateTime('resources_at', 3);
            $table->unsignedTinyInteger('loyalty')->default(100);
            $table->dateTime('loyalty_at', 3);
            $table->unsignedInteger('points')->default(0);
            $table->timestamps(3);

            $table->unique(['x', 'y']);
        });

        Schema::create('village_buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            $table->string('building', 20);
            $table->unsignedTinyInteger('level');

            $table->unique(['village_id', 'building']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('village_buildings');
        Schema::dropIfExists('villages');
    }
};
