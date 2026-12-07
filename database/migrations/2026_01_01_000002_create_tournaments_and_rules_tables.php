<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 120)->unique();
            $table->string('access_code', 16)->unique();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_token_hash', 64)->nullable()->index('idx_tourn_guest_hash');
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->date('event_date')->nullable();
            $table->string('venue', 160)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('visibility', 20)->default('public')->index('idx_tourn_visibility');
            $table->string('status', 24)->default('draft')->index('idx_tourn_status');
            $table->string('format', 32)->default('single_elimination');
            $table->json('format_config')->nullable();
            $table->string('draw_seed', 64)->nullable();
            $table->timestamp('draw_executed_at')->nullable();
            $table->unsignedInteger('max_simultaneous_matches')->default(2);
            $table->unsignedInteger('decks_count')->default(2);
            $table->unsignedInteger('estimated_match_minutes')->default(30);
            $table->unsignedInteger('break_minutes')->default(5);
            $table->unsignedInteger('judges_available')->default(1);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->boolean('is_reported')->default(false);
            $table->text('report_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_user_id', 'status'], 'idx_tourn_owner_status');
        });

        Schema::create('tournament_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('target_points')->default(40);
            $table->unsignedInteger('chicas_to_win')->default(2);
            $table->unsignedInteger('best_of')->default(3);
            $table->json('phase_rules')->nullable();
            $table->unsignedInteger('caida_points')->default(2);
            $table->unsignedInteger('limpia_points')->default(2);
            $table->unsignedInteger('caida_y_limpia_points')->default(4);
            $table->unsignedInteger('ronda_points')->default(2);
            $table->unsignedInteger('ronda_four_cards_points')->default(4);
            $table->unsignedInteger('ronda_disabled_from_points')->nullable()->default(30);
            $table->boolean('carton_enabled')->default(true);
            $table->unsignedInteger('carton_min_cards')->default(20);
            $table->unsignedInteger('carton_base_points')->default(6);
            $table->unsignedInteger('carton_step_points')->default(1);
            $table->boolean('rule_38_only_caida')->default(true);
            $table->boolean('allow_overflow_from_36')->default(true);
            $table->boolean('zapatero_enabled')->default(true);
            $table->unsignedInteger('zapatero_points_threshold')->default(0);
            $table->boolean('penalties_enabled')->default(true);
            $table->string('default_scoring_mode', 20)->default('regulatory');
            $table->boolean('require_confirmation')->default(false);
            $table->json('tiebreakers');
            $table->json('special_rules')->nullable();
            $table->json('snapshot_json')->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'version'], 'uq_tourn_rule_version');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_rules');
        Schema::dropIfExists('tournaments');
    }
};
