<?php

namespace App\Models;

use App\Enums\TableStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentTable extends Model
{
    protected $fillable = [
        'tournament_id',
        'table_number',
        'name',
        'status',
        'assigned_judge_member_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => TableStatus::class,
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function assignedJudge(): BelongsTo
    {
        return $this->belongsTo(TournamentMember::class, 'assigned_judge_member_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class, 'table_id');
    }
}
