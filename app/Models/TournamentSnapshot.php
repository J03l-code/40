<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tournament_id',
        'created_by_user_id',
        'trigger_action',
        'version',
        'payload',
        'checksum',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }
}
