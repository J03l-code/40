<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MatchGame extends Model
{
    protected $fillable = [
        'tournament_id',
        'match_id',
        'game_number',
        'team_a_points',
        'team_b_points',
        'winner_team_id',
        'is_zapatero',
        'status',
        'version',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_zapatero' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function scoreEvents(): HasMany
    {
        return $this->hasMany(ScoreEvent::class, 'match_game_id')->orderBy('id');
    }
}
