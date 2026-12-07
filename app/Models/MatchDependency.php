<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchDependency extends Model
{
    protected $fillable = [
        'tournament_id',
        'source_match_id',
        'target_match_id',
        'outcome_type',
        'target_slot',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function sourceMatch(): BelongsTo
    {
        return $this->belongsTo(TournamentMatch::class, 'source_match_id');
    }

    public function targetMatch(): BelongsTo
    {
        return $this->belongsTo(TournamentMatch::class, 'target_match_id');
    }
}
