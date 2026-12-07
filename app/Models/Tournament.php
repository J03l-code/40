<?php

namespace App\Models;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Tournament extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'slug',
        'access_code',
        'owner_user_id',
        'guest_token_hash',
        'name',
        'description',
        'event_date',
        'venue',
        'logo_path',
        'visibility',
        'status',
        'format',
        'format_config',
        'draw_seed',
        'draw_executed_at',
        'max_simultaneous_matches',
        'decks_count',
        'estimated_match_minutes',
        'break_minutes',
        'judges_available',
        'version',
        'started_at',
        'completed_at',
        'archived_at',
        'champion_team_id',
        'runner_up_team_id',
        'third_place_team_id',
        'is_reported',
        'report_notes',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'visibility' => TournamentVisibility::class,
            'status' => TournamentStatus::class,
            'format' => TournamentFormat::class,
            'format_config' => 'array',
            'draw_executed_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
            'is_reported' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Tournament $tournament): void {
            if (empty($tournament->uuid)) {
                $tournament->uuid = (string) Str::uuid();
            }
            if (empty($tournament->access_code)) {
                $tournament->access_code = static::generateUniqueAccessCode();
            }
            if (empty($tournament->slug)) {
                $tournament->slug = static::generateUniqueSlug($tournament->name);
            }
        });
    }

    public static function generateUniqueAccessCode(): string
    {
        do {
            $code = 'B40-'.strtoupper(Str::random(5));
        } while (static::query()->withTrashed()->where('access_code', $code)->exists());

        return $code;
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'torneo-cuarenta';
        $base = Str::limit($base, 90, '');
        $slug = $base;
        $counter = 1;

        while (static::query()->withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-".Str::lower(Str::random(4)).$counter;
            $counter++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function activeRule(): HasOne
    {
        return $this->hasOne(TournamentRule::class)->latestOfMany('version');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(TournamentRule::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(TournamentMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(TournamentInvitation::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(TournamentStage::class)->orderBy('sequence');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TournamentGroup::class)->orderBy('sequence');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(TournamentRound::class)->orderBy('round_number');
    }

    public function tables(): HasMany
    {
        return $this->hasMany(TournamentTable::class)->orderBy('table_number');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(TournamentMatch::class)->orderBy('match_number');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(TournamentStanding::class)->orderBy('position');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(TournamentSnapshot::class)->latest('id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class)->latest('id');
    }

    public function championTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'champion_team_id');
    }

    public function runnerUpTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'runner_up_team_id');
    }

    public function thirdPlaceTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'third_place_team_id');
    }

    public function bumpVersion(): void
    {
        $this->increment('version');
    }

    public function progressPercentage(): int
    {
        $total = $this->matches()->where('is_bye', false)->count();
        if ($total === 0) {
            return 0;
        }
        $done = $this->matches()->where('is_bye', false)->where('status', 'completed')->count();

        return (int) round(($done / $total) * 100);
    }
}
