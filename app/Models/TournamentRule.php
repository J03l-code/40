<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentRule extends Model
{
    protected $fillable = [
        'tournament_id',
        'version',
        'target_points',
        'chicas_to_win',
        'best_of',
        'phase_rules',
        'caida_points',
        'limpia_points',
        'caida_y_limpia_points',
        'ronda_points',
        'ronda_four_cards_points',
        'ronda_disabled_from_points',
        'carton_enabled',
        'carton_min_cards',
        'carton_base_points',
        'carton_step_points',
        'rule_38_only_caida',
        'allow_overflow_from_36',
        'zapatero_enabled',
        'zapatero_points_threshold',
        'penalties_enabled',
        'default_scoring_mode',
        'require_confirmation',
        'tiebreakers',
        'special_rules',
        'snapshot_json',
    ];

    protected function casts(): array
    {
        return [
            'phase_rules' => 'array',
            'carton_enabled' => 'boolean',
            'rule_38_only_caida' => 'boolean',
            'allow_overflow_from_36' => 'boolean',
            'zapatero_enabled' => 'boolean',
            'penalties_enabled' => 'boolean',
            'require_confirmation' => 'boolean',
            'tiebreakers' => 'array',
            'special_rules' => 'array',
            'snapshot_json' => 'array',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    /**
     * Resolve chicas required for a given bracket/stage phase.
     *
     * @return array{chicas_to_win: int, best_of: int}
     */
    public function chicasForPhase(string $phaseKey): array
    {
        $override = $this->phase_rules[$phaseKey] ?? null;
        if (is_array($override) && isset($override['best_of'])) {
            $bestOf = max(1, (int) $override['best_of']);
            $toWin = (int) ceil($bestOf / 2);

            return ['chicas_to_win' => $toWin, 'best_of' => $bestOf];
        }

        return [
            'chicas_to_win' => max(1, (int) $this->chicas_to_win),
            'best_of' => max(1, (int) $this->best_of),
        ];
    }
}
