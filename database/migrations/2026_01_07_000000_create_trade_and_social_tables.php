<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            // Angaben je Paket, in ganzen Einheiten
            $table->string('sell_resource', 10);
            $table->unsignedInteger('sell_amount');
            $table->string('buy_resource', 10);
            $table->unsignedInteger('buy_amount');
            // Noch verfügbare Pakete. Bei 0 ist das Angebot erledigt.
            $table->unsignedInteger('lots');
            $table->unsignedInteger('merchants_per_lot');
            $table->timestamps(3);

            $table->index(['lots', 'sell_resource']);
        });

        Schema::create('trade_transports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('origin_village_id')->constrained('villages')->cascadeOnDelete();
            $table->foreignId('target_village_id')->constrained('villages')->cascadeOnDelete();
            $table->unsignedInteger('wood')->default(0);
            $table->unsignedInteger('clay')->default(0);
            $table->unsignedInteger('iron')->default(0);
            $table->unsignedInteger('merchants');
            $table->dateTime('departs_at', 3);
            $table->dateTime('arrives_at', 3);
            // Ab dann sind die Händler wieder frei
            $table->dateTime('returns_at', 3);
            $table->string('status', 10);
            $table->timestamps(3);

            $table->index(['origin_village_id', 'returns_at']);
            $table->index(['target_village_id', 'status']);
        });

        Schema::create('tribes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            $table->string('tag', 6)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('tribe_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            // Eindeutig: Jeder gehört höchstens einem Stamm an.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('role', 10);
            $table->timestamp('joined_at');
        });

        Schema::create('tribe_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');

            $table->unique(['tribe_id', 'user_id']);
        });

        Schema::create('forum_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tribe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 80);
            $table->boolean('pinned')->default(false);
            $table->boolean('closed')->default(false);
            // Neuester Beitrag, für Sortierung und "ungelesen"
            $table->unsignedBigInteger('last_post_id')->default(0);
            $table->timestamps();

            $table->index(['tribe_id', 'pinned', 'last_post_id']);
        });

        Schema::create('forum_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forum_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('forum_reads', function (Blueprint $table) {
            $table->foreignId('forum_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('read_post_id');

            $table->primary(['forum_thread_id', 'user_id']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 80);
            $table->unsignedBigInteger('last_message_id')->default(0);
            $table->timestamps();
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Bis zu dieser Nachricht gelesen beziehungsweise für sich gelöscht
            $table->unsignedBigInteger('read_message_id')->default(0);
            $table->unsignedBigInteger('cleared_message_id')->default(0);

            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['messages', 'conversation_participants', 'conversations', 'forum_reads', 'forum_posts', 'forum_threads',
            'tribe_invitations', 'tribe_members', 'tribes', 'trade_transports', 'market_offers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
