<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('ban_reason', 200)->nullable()->after('banned_until');
        });

        Schema::create('player_logins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            // Fingerabdrücke, aus denen sich Adresse und Browser nicht ablesen lassen
            $table->char('ip_hash', 32);
            $table->char('agent_hash', 32);

            $table->unique(['user_id', 'day', 'ip_hash', 'agent_hash']);
            $table->index(['day', 'ip_hash', 'user_id']);
        });

        Schema::create('multi_account_flags', function (Blueprint $table) {
            $table->id();
            // Die kleinere ID steht immer in user_a_id.
            $table->foreignId('user_a_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_b_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('score');
            $table->json('evidence');
            $table->string('status', 10)->default('open');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['user_a_id', 'user_b_id']);
            $table->index(['status', 'score']);
        });

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reported_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 10);
            $table->unsignedBigInteger('reference_id');
            // Kopie des Texts: bleibt prüfbar, wenn das Original gelöscht wird
            $table->text('content')->nullable();
            $table->string('reason', 500);
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable()->index();
            $table->timestamp('created_at');

            $table->unique(['reporter_id', 'type', 'reference_id']);
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();

            $table->primary(['user_id', 'blocked_id']);
        });

        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            // Leer = über die Befehlszeile
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('target_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->string('details', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['admin_actions', 'user_blocks', 'content_reports', 'multi_account_flags', 'player_logins'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ban_reason'));
    }
};
