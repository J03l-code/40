<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentStanding extends Model
{
    protected $fillable = [
        'tournament_id',
        'stage_id',
        'group_id',
        'team_id',
        'position',
        'played',
        'won',
        'lost',
        'byes',
        'chicas_won',
        'chicas_lost',
        'points_for',
        'points_against',
        'points_diff',
        'win_percentage',
        'buchholz',
        'sonneborn_berger',
        'tiebreak_notes',
    ];

    protected function casts(): array
    {
        return [
            'win_percentage' => 'float',
            'buchholz' => 'float',
            'sonneborn_berger' => 'float',
            'tiebreak_notes' => 'array',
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

    public function group(): BelongsTo
    {
        return $this->belongsTo(TournamentGroup::class, 'group_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
