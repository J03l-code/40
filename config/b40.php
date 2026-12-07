<?php

return [
    'brand' => [
        'name' => env('KEEP_J40_ENV_NAME', 'J40'),
        'slogan' => env('KEEP_J40_ENV_SLOGAN', 'El Cuarenta ecuatoriano, llevado al siguiente nivel.'),
        'primary_color' => env('KEEP_J40_ENV_PRI', '#16583D'),
        'dark_color' => env('KEEP_J40_ENV_DARK', '#123B2B'),
        'ivory_color' => env('KEEP_J40_ENV_IVO', '#F7F7F2'),
        'gold_color' => env('KEEP_J40_ENV_GOLD', '#D4AF37'),
        'graphite_color' => env('KEEP_J40_ENV_GRA', '#172E24'),
    ],

    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Guayaquil'),

    'limits' => [
        'min_teams' => 2,
        'max_teams' => (int) env('KEEP_J40_ENV_MAXT', 256),
        'max_tables' => (int) env('KEEP_J40_ENV_MAXTB', 128),
        'max_swiss_rounds' => 15,
    ],

    'polling' => [
        'scorer_ms' => 2000,
        'live_ms' => 3500,
        'big_screen_ms' => 4000,
        'idle_ms' => 12000,
    ],

    'default_rules' => [
        'target_points' => 40,
        'chicas_to_win' => 2,
        'best_of' => 3,
        'caida_points' => 2,
        'limpia_points' => 2,
        'caida_y_limpia_points' => 4,
        'ronda_points' => 2,
        'ronda_four_cards_points' => 4,
        'ronda_disabled_from_points' => 30,
        'carton_enabled' => true,
        'carton_min_cards' => 20,
        'carton_base_points' => 6,
        'carton_step_points' => 1,
        'rule_38_only_caida' => true,
        'allow_overflow_from_36' => true,
        'zapatero_enabled' => true,
        'zapatero_points_threshold' => 0,
        'penalties_enabled' => true,
        'default_scoring_mode' => 'regulatory',
        'require_confirmation' => false,
        'tiebreakers' => [
            'wins',
            'head_to_head',
            'chica_diff',
            'point_diff',
            'points_for',
            'buchholz',
            'playoff',
            'audited_draw',
        ],
    ],
];
