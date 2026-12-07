<?php

namespace App\Models;

use App\Enums\ScoreEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScoreEvent extends Model
{
    protected $fillable = [
        'tournament_id',
        'match_id',
        'match_game_id',
        'team_id',
        'operation_uuid',
        'event_type',
        'points_delta',
        'team_a_score_after',
        'team_b_score_after',
        'recorded_by_user_id',
        'recorded_by_member_id',
        'reverses_event_id',
        'is_reversed',
        'reason',
        'metadata',
        'client_timestamp',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => ScoreEventType::class,
            'is_reversed' => 'boolean',
            'metadata' => 'array',
            'client_timestamp' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(TournamentMatch::class, 'match_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(MatchGame::class, 'match_game_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function reversesEvent(): BelongsTo
    {
        return $this->belongsTo(ScoreEvent::class, 'reverses_event_id');
    }
}
