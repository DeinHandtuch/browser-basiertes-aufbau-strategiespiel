<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rundmeldungen der Spielleitung an alle Spieler
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 80);
            $table->text('body');
            $table->timestamp('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            // Bis hierhin hat der Spieler Rundmeldungen weggeklickt.
            $table->unsignedBigInteger('seen_announcement_id')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('seen_announcement_id'));
        Schema::dropIfExists('announcements');
    }
};
