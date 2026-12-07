<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    protected $fillable = [
        'user_id',
        'theme',
        'timezone',
        'sound_enabled',
        'reduced_motion',
        'locale',
        'preferences',
    ];

    protected function casts(): array
    {
        return [
            'sound_enabled' => 'boolean',
            'reduced_motion' => 'boolean',
            'preferences' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
