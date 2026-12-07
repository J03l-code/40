<?php

namespace App\Models;

use App\Enums\TournamentRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentMember extends Model
{
    protected $fillable = [
        'tournament_id',
        'user_id',
        'team_id',
        'display_name',
        'role',
        'permissions',
        'assigned_table_ids',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'role' => TournamentRole::class,
            'permissions' => 'array',
            'assigned_table_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->role === TournamentRole::Owner) {
            return true;
        }

        $perms = $this->permissions ?? $this->role->defaultPermissions();

        return in_array($permission, $perms, true);
    }
}
