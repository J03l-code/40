<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('stage_type', 40);
            $table->unsignedInteger('sequence')->default(1);
            $table->string('status', 24)->default('pending');
            $table->json('config')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'code'], 'uq_stage_tourn_code');
        });

        Schema::create('tournament_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('name', 80);
            $table->unsignedInteger('sequence')->default(1);
            $table->timestamps();

            $table->unique(['stage_id', 'code'], 'uq_group_stage_code');
        });

        Schema::create('group_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained('tournament_groups')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->unsignedInteger('seed')->default(1);
            $table->timestamps();

            $table->unique(['group_id', 'team_id'], 'uq_gm_group_team');
        });

        Schema::create('tournament_rounds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tournament_groups')->cascadeOnDelete();
            $table->unsignedInteger('round_number');
            $table->string('name', 100);
            $table->string('bracket_side', 24)->default('main');
            $table->string('status', 24)->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->index(['stage_id', 'round_number'], 'idx_rounds_stage_num');
        });

        Schema::create('tournament_tables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->unsignedInteger('table_number');
            $table->string('name', 80);
            $table->string('status', 24)->default('available')->index('idx_tables_status');
            $table->foreignId('assigned_judge_member_id')->nullable()->constrained('tournament_members')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'table_number'], 'uq_tables_tourn_num');
        });

        Schema::create('matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('tournament_stages')->cascadeOnDelete();
            $table->foreignId('round_id')->constrained('tournament_rounds')->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tournament_groups')->nullOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('tournament_tables')->nullOnDelete();
            $table->unsignedInteger('match_number');
            $table->unsignedInteger('bracket_position')->default(1);
            $table->string('bracket_side', 24)->default('main');
            $table->foreignId('team_a_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('team_b_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('loser_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedInteger('team_a_chicas')->default(0);
            $table->unsignedInteger('team_b_chicas')->default(0);
            $table->unsignedInteger('team_a_total_points')->default(0);
            $table->unsignedInteger('team_b_total_points')->default(0);
            $table->unsignedInteger('chicas_to_win')->default(2);
            $table->unsignedInteger('best_of')->default(3);
            $table->boolean('is_bye')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_walkover')->default(false);
            $table->string('status', 28)->default('pending');
            $table->foreignId('active_scorer_member_id')->nullable()->constrained('tournament_members')->nullOnDelete();
            $table->timestamp('active_scorer_lock_expires_at')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'match_number'], 'uq_matches_tourn_num');
            $table->index(['tournament_id', 'status'], 'idx_matches_tourn_status');
            $table->index(['tournament_id', 'round_id'], 'idx_matches_tourn_round');
        });

        Schema::create('match_dependencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('source_match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignId('target_match_id')->constrained('matches')->cascadeOnDelete();
            $table->string('outcome_type', 16)->default('winner');
            $table->string('target_slot', 16);
            $table->timestamps();

            $table->unique(['target_match_id', 'target_slot'], 'uq_dep_target_slot');
            $table->index(['source_match_id', 'outcome_type'], 'idx_dep_source_outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_dependencies');
        Schema::dropIfExists('matches');
        Schema::dropIfExists('tournament_tables');
        Schema::dropIfExists('tournament_rounds');
        Schema::dropIfExists('group_members');
        Schema::dropIfExists('tournament_groups');
        Schema::dropIfExists('tournament_stages');
    }
};
