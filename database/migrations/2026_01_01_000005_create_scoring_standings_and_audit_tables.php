<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_games', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->unsignedInteger('game_number');
            $table->unsignedInteger('team_a_points')->default(0);
            $table->unsignedInteger('team_b_points')->default(0);
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->boolean('is_zapatero')->default(false);
            $table->string('status', 24)->default('in_progress');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['match_id', 'game_number'], 'uq_mg_match_num');
        });

        Schema::create('score_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('match_game_id')->constrained('match_games')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('operation_uuid', 64)->unique();
            $table->string('event_type', 32);
            $table->integer('points_delta');
            $table->unsignedInteger('team_a_score_after')->default(0);
            $table->unsignedInteger('team_b_score_after')->default(0);
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_member_id')->nullable()->constrained('tournament_members')->nullOnDelete();
            $table->foreignId('reverses_event_id')->nullable()->constrained('score_events')->nullOnDelete();
            $table->boolean('is_reversed')->default(false);
            $table->string('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('client_timestamp')->nullable();
            $table->timestamps();

            $table->index(['match_id', 'match_game_id'], 'idx_se_match_game');
            $table->index(['tournament_id', 'created_at'], 'idx_se_tourn_time');
        });

        Schema::create('match_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('table_id')->constrained('tournament_tables')->cascadeOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('released_at')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->index(['tournament_id', 'table_id', 'status'], 'idx_ma_tourn_table_status');
        });

        Schema::create('match_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by_member_id')->nullable()->constrained('tournament_members')->nullOnDelete();
            $table->string('role', 24);
            $table->string('status', 24)->default('confirmed');
            $table->text('notes')->nullable();
            $table->timestamp('confirmed_at');
            $table->timestamps();

            $table->index(['match_id', 'status'], 'idx_mc_match_status');
        });

        Schema::create('tournament_standings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tournament_groups')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('played')->default(0);
            $table->unsignedInteger('won')->default(0);
            $table->unsignedInteger('lost')->default(0);
            $table->unsignedInteger('byes')->default(0);
            $table->unsignedInteger('chicas_won')->default(0);
            $table->unsignedInteger('chicas_lost')->default(0);
            $table->unsignedInteger('points_for')->default(0);
            $table->unsignedInteger('points_against')->default(0);
            $table->integer('points_diff')->default(0);
            $table->decimal('win_percentage', 6, 4)->default(0);
            $table->decimal('buchholz', 8, 2)->default(0);
            $table->decimal('sonneborn_berger', 8, 2)->default(0);
            $table->json('tiebreak_notes')->nullable();
            $table->timestamps();

            $table->unique(['stage_id', 'group_id', 'team_id'], 'uq_standings_stage_group_team');
            $table->index(['tournament_id', 'position'], 'idx_standings_tourn_pos');
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->nullable()->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('tournament_member_id')->nullable()->constrained('tournament_members')->cascadeOnDelete();
            $table->string('type', 48);
            $table->string('title', 160);
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at'], 'idx_notif_user_read');
            $table->index(['tournament_id', 'created_at'], 'idx_notif_tourn_time');
        });

        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->nullable()->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->nullable();
            $table->string('action', 64)->index('idx_al_action');
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tournament_id', 'created_at'], 'idx_al_tourn_time');
        });

        Schema::create('tournament_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger_action', 64);
            $table->unsignedBigInteger('version');
            $table->longText('payload');
            $table->string('checksum', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tournament_id', 'version'], 'idx_ts_tourn_ver');
        });

        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->nullable()->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('match_id')->nullable()->constrained('matches')->nullOnDelete();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('severity', 20)->default('medium');
            $table->string('category', 32)->default('other');
            $table->string('title', 160);
            $table->text('description');
            $table->string('status', 24)->default('open');
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'severity'], 'idx_inc_status_sev');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('tournament_snapshots');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('tournament_standings');
        Schema::dropIfExists('match_confirmations');
        Schema::dropIfExists('match_assignments');
        Schema::dropIfExists('score_events');
        Schema::dropIfExists('match_games');
    }
};
