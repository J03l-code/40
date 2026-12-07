<?php

namespace App\Models;

use App\Enums\MatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentMatch extends Model
{
    protected $table = 'matches';

    protected $fillable = [
        'tournament_id',
        'stage_id',
        'round_id',
        'group_id',
        'table_id',
        'match_number',
        'bracket_position',
        'bracket_side',
        'team_a_id',
        'team_b_id',
        'winner_team_id',
        'loser_team_id',
        'team_a_chicas',
        'team_b_chicas',
        'team_a_total_points',
        'team_b_total_points',
        'chicas_to_win',
        'best_of',
        'is_bye',
        'is_locked',
        'is_walkover',
        'status',
        'active_scorer_member_id',
        'active_scorer_lock_expires_at',
        'version',
        'scheduled_at',
        'started_at',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_bye' => 'boolean',
            'is_locked' => 'boolean',
            'is_walkover' => 'boolean',
            'status' => MatchStatus::class,
            'active_scorer_lock_expires_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(TournamentStage::class, 'stage_id');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(TournamentRound::class, 'round_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TournamentGroup::class, 'group_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(TournamentTable::class, 'table_id');
    }

    public function teamA(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_a_id');
    }

    public function teamB(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_b_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function loser(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'loser_team_id');
    }

    public function games(): HasMany
    {
        return $this->hasMany(MatchGame::class, 'match_id')->orderBy('game_number');
    }

    public function scoreEvents(): HasMany
    {
        return $this->hasMany(ScoreEvent::class, 'match_id')->orderBy('id');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(MatchConfirmation::class, 'match_id');
    }

    public function outgoingDependencies(): HasMany
    {
        return $this->hasMany(MatchDependency::class, 'source_match_id');
    }

    public function incomingDependencies(): HasMany
    {
        return $this->hasMany(MatchDependency::class, 'target_match_id');
    }

    public function isReadyToStart(): bool
    {
        return ! $this->is_bye
            && $this->team_a_id !== null
            && $this->team_b_id !== null
            && in_array($this->status, [MatchStatus::Pending, MatchStatus::Scheduled], true);
    }
}
