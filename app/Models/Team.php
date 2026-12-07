<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'tournament_id',
        'code',
        'name',
        'is_auto_named',
        'color',
        'photo_path',
        'draw_seed_order',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'is_auto_named' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'team_players')
            ->withPivot('slot')
            ->orderByPivot('slot')
            ->withTimestamps();
    }

    public function teamPlayers(): HasMany
    {
        return $this->hasMany(TeamPlayer::class)->orderBy('slot');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(TournamentStanding::class);
    }
}
