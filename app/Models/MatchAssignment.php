<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchAssignment extends Model
{
    protected $fillable = [
        'tournament_id',
        'match_id',
        'table_id',
        'assigned_by_user_id',
        'assigned_at',
        'released_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'released_at' => 'datetime',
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

    public function table(): BelongsTo
    {
        return $this->belongsTo(TournamentTable::class, 'table_id');
    }
}
