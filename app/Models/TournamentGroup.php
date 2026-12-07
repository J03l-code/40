<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TournamentGroup extends Model
{
    protected $fillable = [
        'tournament_id',
        'stage_id',
        'code',
        'name',
        'sequence',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(TournamentStage::class, 'stage_id');
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'group_members', 'group_id', 'team_id')
            ->withPivot('seed')
            ->orderByPivot('seed')
            ->withTimestamps();
    }

    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class, 'group_id')->orderBy('seed');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class, 'group_id')->orderBy('match_number');
    }
}
