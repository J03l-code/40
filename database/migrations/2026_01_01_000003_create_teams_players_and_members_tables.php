<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('players', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('nickname', 80)->nullable();
            $table->boolean('is_duplicate_name_warned')->default(false);
            $table->timestamps();

            $table->index(['tournament_id', 'name'], 'idx_players_tourn_name');
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('name', 140);
            $table->boolean('is_auto_named')->default(true);
            $table->string('color', 7)->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->unsignedInteger('draw_seed_order')->nullable();
            $table->string('status', 24)->default('active');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'code'], 'uq_teams_tourn_code');
            $table->index(['tournament_id', 'draw_seed_order'], 'idx_teams_tourn_seed');
        });

        Schema::create('team_players', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('players')->cascadeOnDelete();
            $table->unsignedTinyInteger('slot');
            $table->timestamps();

            $table->unique(['team_id', 'slot'], 'uq_tp_team_slot');
            $table->unique(['team_id', 'player_id'], 'uq_tp_team_player');
        });

        Schema::table('tournaments', function (Blueprint $table): void {
            $table->foreignId('champion_team_id')->nullable()->after('archived_at')->constrained('teams')->nullOnDelete();
            $table->foreignId('runner_up_team_id')->nullable()->after('champion_team_id')->constrained('teams')->nullOnDelete();
            $table->foreignId('third_place_team_id')->nullable()->after('runner_up_team_id')->constrained('teams')->nullOnDelete();
        });

        Schema::create('tournament_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('display_name', 120);
            $table->string('role', 24)->index('idx_tm_role');
            $table->json('permissions')->nullable();
            $table->json('assigned_table_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tournament_id', 'user_id'], 'idx_tm_tourn_user');
        });

        Schema::create('tournament_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('short_code', 16)->unique();
            $table->string('role', 24);
            $table->json('permissions')->nullable();
            $table->json('assigned_table_ids')->nullable();
            $table->string('label', 120)->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tournament_id', 'role'], 'idx_inv_tourn_role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_invitations');
        Schema::dropIfExists('tournament_members');

        Schema::table('tournaments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('third_place_team_id');
            $table->dropConstrainedForeignId('runner_up_team_id');
            $table->dropConstrainedForeignId('champion_team_id');
        });

        Schema::dropIfExists('team_players');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('players');
    }
};
