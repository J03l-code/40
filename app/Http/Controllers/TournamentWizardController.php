<?php

namespace App\Http\Controllers;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Tournament;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\BracketGenerator;
use App\Services\Tournament\FormatAdvisorService;
use App\Services\Tournament\MatchScheduler;
use App\Services\Tournament\TournamentFormatService;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TournamentWizardController extends Controller
{
    public function __construct(
        private readonly TournamentService $tournamentService,
        private readonly TournamentFormatService $formatService,
        private readonly FormatAdvisorService $advisor,
        private readonly BracketGenerator $bracketGenerator,
        private readonly MatchScheduler $scheduler,
        private readonly TournamentPermissionService $permissions,
    ) {}

    public function create(Request $request): View
    {
        return view('tournaments.wizard', [
            'tournament' => null,
            'step' => 1,
            'isQuickGuest' => $request->user() === null,
            'defaultRules' => config('b40.default_rules'),
        ]);
    }

    public function storeStep1(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'event_date' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:160'],
            'visibility' => ['required', Rule::in(['public', 'unlisted', 'private'])],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'name.required' => 'Asigna un nombre a tu campeonato.',
        ]);

        $res = $this->tournamentService->createTournament([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'event_date' => $validated['event_date'] ?? now()->toDateString(),
            'venue' => $validated['venue'] ?? null,
            'visibility' => TournamentVisibility::from($validated['visibility']),
        ], $request->user());

        /** @var Tournament $tournament */
        $tournament = $res['tournament'];

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store("tournaments/{$tournament->id}", 'public');
            $tournament->update(['logo_path' => $path]);
        }

        if ($res['guest_recovery_token'] !== null) {
            $guestTokens = (array) $request->session()->get('b40_guest_tournaments', []);
            $guestTokens[$tournament->id] = $res['guest_recovery_token'];
            $request->session()->put('b40_guest_tournaments', $guestTokens);
            $request->session()->flash('guest_recovery_token', $res['guest_recovery_token']);
        }

        return redirect()->route('tournaments.wizard.step', ['tournament' => $tournament, 'step' => 2]);
    }

    public function editStep(Request $request, Tournament $tournament, int $step = 1): View
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $step = max(1, min(6, $step));
        $tournament->load(['teams.players', 'activeRule', 'tables']);

        $reviewEstimate = null;
        $advisorOptions = [];
        $teamCount = $tournament->teams()->where('status', 'active')->count();

        if ($teamCount >= 2) {
            $reviewEstimate = $this->formatService->estimateSchedule(
                $tournament->format,
                $teamCount,
                max(1, $tournament->tables->count()),
                max(1, $tournament->decks_count),
                $tournament->estimated_match_minutes,
                $tournament->break_minutes,
                $tournament->format_config ?? [],
            );

            $advisorOptions = $this->advisor->recommend(
                teamCount: $teamCount,
                tablesCount: max(1, $tournament->tables->count()),
                decksCount: max(1, $tournament->decks_count),
                availableMinutes: 0,
                matchMinutes: $tournament->estimated_match_minutes,
                breakMinutes: $tournament->break_minutes,
            );
        }

        return view('tournaments.wizard', [
            'tournament' => $tournament,
            'step' => $step,
            'isQuickGuest' => $request->user() === null,
            'defaultRules' => config('b40.default_rules'),
            'reviewEstimate' => $reviewEstimate,
            'advisorOptions' => $advisorOptions,
        ]);
    }

    public function updateStep(Request $request, Tournament $tournament, int $step): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        if ($step === 1) {
            $validated = $request->validate([
                'name' => ['required', 'string', 'min:3', 'max:160'],
                'description' => ['nullable', 'string', 'max:2000'],
                'event_date' => ['nullable', 'date'],
                'venue' => ['nullable', 'string', 'max:160'],
                'visibility' => ['required', Rule::in(['public', 'unlisted', 'private'])],
                'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            ]);

            $payload = [
                'name' => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'event_date' => $validated['event_date'] ?? null,
                'venue' => $validated['venue'] ?? null,
                'visibility' => TournamentVisibility::from($validated['visibility']),
            ];

            if ($request->hasFile('logo')) {
                $payload['logo_path'] = $request->file('logo')->store("tournaments/{$tournament->id}", 'public');
            }

            $tournament->update($payload);

            return redirect()->route('tournaments.wizard.step', [$tournament, 2]);
        }

        if ($step === 3) {
            $validated = $request->validate([
                'format' => ['required', Rule::in(array_column(TournamentFormat::cases(), 'value'))],
                'third_place_match' => ['nullable', 'boolean'],
                'round_robin_legs' => ['nullable', 'integer', 'min:1', 'max:2'],
                'swiss_rounds' => ['nullable', 'integer', 'min:2', 'max:15'],
                'swiss_qualifiers' => ['nullable', 'integer', 'in:0,2,4,8,16'],
                'group_count' => ['nullable', 'integer', 'min:2', 'max:16'],
                'qualifiers_per_group' => ['nullable', 'integer', 'min:1', 'max:4'],
                'best_runners_up' => ['nullable', 'integer', 'min:0', 'max:4'],
                'best_thirds' => ['nullable', 'integer', 'min:0', 'max:4'],
                'double_elim_grand_final_reset' => ['nullable', 'boolean'],
            ]);

            $tournament->update([
                'format' => TournamentFormat::from($validated['format']),
                'format_config' => [
                    'third_place_match' => $request->boolean('third_place_match'),
                    'round_robin_legs' => (int) ($validated['round_robin_legs'] ?? 1),
                    'swiss_rounds' => (int) ($validated['swiss_rounds'] ?? 3),
                    'swiss_qualifiers' => (int) ($validated['swiss_qualifiers'] ?? 0),
                    'group_count' => (int) ($validated['group_count'] ?? 2),
                    'qualifiers_per_group' => (int) ($validated['qualifiers_per_group'] ?? 2),
                    'best_runners_up' => (int) ($validated['best_runners_up'] ?? 0),
                    'best_thirds' => (int) ($validated['best_thirds'] ?? 0),
                    'double_elim_grand_final_reset' => $request->boolean('double_elim_grand_final_reset', true),
                ],
            ]);

            return redirect()->route('tournaments.wizard.step', [$tournament, 4]);
        }

        if ($step === 4) {
            $validated = $request->validate([
                'target_points' => ['required', 'integer', 'min:10', 'max:100'],
                'best_of' => ['required', 'integer', 'in:1,3,5'],
                'caida_points' => ['required', 'integer', 'min:1', 'max:10'],
                'limpia_points' => ['required', 'integer', 'min:1', 'max:10'],
                'caida_y_limpia_points' => ['required', 'integer', 'min:1', 'max:20'],
                'ronda_points' => ['required', 'integer', 'min:1', 'max:10'],
                'ronda_four_cards_points' => ['required', 'integer', 'min:1', 'max:20'],
                'ronda_disabled_from_points' => ['nullable', 'integer', 'min:0', 'max:100'],
                'carton_min_cards' => ['required', 'integer', 'min:10', 'max:30'],
                'carton_base_points' => ['required', 'integer', 'min:1', 'max:20'],
                'carton_step_points' => ['required', 'integer', 'min:1', 'max:5'],
                'default_scoring_mode' => ['required', 'in:regulatory,quick'],
                'semifinal_best_of' => ['nullable', 'integer', 'in:1,3,5'],
                'final_best_of' => ['nullable', 'integer', 'in:1,3,5'],
            ]);

            $phaseRules = [];
            if (! empty($validated['semifinal_best_of'])) {
                $phaseRules['semifinal'] = ['best_of' => (int) $validated['semifinal_best_of']];
            }
            if (! empty($validated['final_best_of'])) {
                $phaseRules['final'] = ['best_of' => (int) $validated['final_best_of']];
                $phaseRules['grand_final'] = ['best_of' => (int) $validated['final_best_of']];
            }

            $this->tournamentService->saveRules($tournament, [
                'target_points' => (int) $validated['target_points'],
                'best_of' => (int) $validated['best_of'],
                'phase_rules' => $phaseRules ?: null,
                'caida_points' => (int) $validated['caida_points'],
                'limpia_points' => (int) $validated['limpia_points'],
                'caida_y_limpia_points' => (int) $validated['caida_y_limpia_points'],
                'ronda_points' => (int) $validated['ronda_points'],
                'ronda_four_cards_points' => (int) $validated['ronda_four_cards_points'],
                'ronda_disabled_from_points' => $validated['ronda_disabled_from_points'] !== null ? (int) $validated['ronda_disabled_from_points'] : null,
                'carton_enabled' => $request->boolean('carton_enabled'),
                'carton_min_cards' => (int) $validated['carton_min_cards'],
                'carton_base_points' => (int) $validated['carton_base_points'],
                'carton_step_points' => (int) $validated['carton_step_points'],
                'rule_38_only_caida' => $request->boolean('rule_38_only_caida'),
                'allow_overflow_from_36' => $request->boolean('allow_overflow_from_36'),
                'zapatero_enabled' => $request->boolean('zapatero_enabled'),
                'penalties_enabled' => $request->boolean('penalties_enabled'),
                'default_scoring_mode' => $validated['default_scoring_mode'],
                'require_confirmation' => $request->boolean('require_confirmation'),
            ], $request->user());

            return redirect()->route('tournaments.wizard.step', [$tournament, 5]);
        }

        if ($step === 5) {
            $validated = $request->validate([
                'tables_count' => ['required', 'integer', 'min:1', 'max:128'],
                'decks_count' => ['required', 'integer', 'min:1', 'max:128'],
                'estimated_match_minutes' => ['required', 'integer', 'min:5', 'max:180'],
                'break_minutes' => ['required', 'integer', 'min:0', 'max:60'],
                'judges_available' => ['required', 'integer', 'min:1', 'max:128'],
                'max_simultaneous_matches' => ['required', 'integer', 'min:1', 'max:128'],
            ]);

            $tournament->update([
                'decks_count' => (int) $validated['decks_count'],
                'estimated_match_minutes' => (int) $validated['estimated_match_minutes'],
                'break_minutes' => (int) $validated['break_minutes'],
                'judges_available' => (int) $validated['judges_available'],
                'max_simultaneous_matches' => (int) $validated['max_simultaneous_matches'],
            ]);

            $this->tournamentService->syncTablesCount($tournament, (int) $validated['tables_count']);

            return redirect()->route('tournaments.wizard.step', [$tournament, 6]);
        }

        return redirect()->route('tournaments.wizard.step', [$tournament, 6]);
    }

    public function confirmAndLaunch(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $action = (string) $request->input('launch_mode', 'start');
        $seed = $request->input('draw_seed');

        if ($tournament->teams()->where('status', 'active')->count() < 2) {
            return redirect()->route('tournaments.wizard.step', [$tournament, 2])
                ->withErrors(['teams' => 'Debes registrar al menos 2 parejas antes de generar el campeonato.']);
        }

        $plan = $this->bracketGenerator->preview($tournament, is_string($seed) ? $seed : null);
        $this->bracketGenerator->persistPlan($tournament, $plan, $request->user());

        if ($action === 'ready') {
            $tournament->update(['status' => TournamentStatus::Ready]);

            return redirect()->route('tournaments.brackets', $tournament)
                ->with('status', 'Cuadro generado y guardado. Puedes ajustar las llaves antes de iniciar oficialmente.');
        }

        $this->tournamentService->startTournament($tournament, $request->user(), $plan->seed);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', "¡{$tournament->name} iniciado oficialmente! Ya puedes asignar mesas y anotar partidas.");
    }

    public function quickLaunch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'pairs_text' => ['required', 'string', 'min:3'],
            'tables_count' => ['required', 'integer', 'min:1', 'max:64'],
            'quick_format' => ['required', 'in:single_elimination,round_robin,group_stage'],
            'best_of' => ['nullable', 'integer', 'in:1,3'],
        ], [
            'name.required' => 'Ponle un nombre a tu campeonato.',
            'pairs_text.required' => 'Escribe al menos 2 parejas (una por línea).',
        ]);

        $res = $this->tournamentService->createTournament([
            'name' => trim($validated['name']),
            'visibility' => TournamentVisibility::Public,
            'format' => TournamentFormat::from($validated['quick_format']),
            'tables_count' => (int) $validated['tables_count'],
            'decks_count' => (int) $validated['tables_count'],
            'rules' => [
                'best_of' => (int) ($validated['best_of'] ?? 3),
            ],
        ], $request->user());

        /** @var Tournament $tournament */
        $tournament = $res['tournament'];

        $summary = $this->tournamentService->importTeamsFromText($tournament, $validated['pairs_text'], $request->user());
        if ($summary['imported'] < 2) {
            $tournament->forceDelete();

            return back()->withInput()->withErrors([
                'pairs_text' => 'Necesitas al menos 2 parejas válidas (ejemplo: "Ana, Carlos" en cada línea).',
            ]);
        }

        if ($validated['quick_format'] === 'group_stage') {
            $imported = $summary['imported'];
            $tournament->update([
                'format_config' => [
                    'group_count' => $imported >= 6 ? ($imported >= 12 ? 4 : 2) : 1,
                    'qualifiers_per_group' => $imported >= 6 ? 2 : min(4, $imported),
                    'third_place_match' => $imported >= 4,
                ],
            ]);
        } elseif ($validated['quick_format'] === 'single_elimination') {
            $tournament->update([
                'format_config' => [
                    'third_place_match' => $summary['imported'] >= 4,
                ],
            ]);
        }

        if ($res['guest_recovery_token'] !== null) {
            $guestTokens = (array) $request->session()->get('b40_guest_tournaments', []);
            $guestTokens[$tournament->id] = $res['guest_recovery_token'];
            $request->session()->put('b40_guest_tournaments', $guestTokens);
            $request->session()->flash('guest_recovery_token', $res['guest_recovery_token']);
        }

        $this->tournamentService->startTournament($tournament, $request->user());
        $this->scheduler->autoAssignAvailableTables($tournament, $request->user(), markInPlay: true);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', "¡Listo! Armamos las llaves y asignamos las mesas para \"{$tournament->name}\". ¡A jugar Cuarenta!");
    }

    public function quickLaunchExisting(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        if ($tournament->teams()->where('status', 'active')->count() < 2) {
            return back()->withErrors(['teams' => 'Agrega al menos 2 parejas para armar las llaves.']);
        }

        $this->tournamentService->startTournament($tournament, $request->user());
        $this->scheduler->autoAssignAvailableTables($tournament, $request->user(), markInPlay: true);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', '¡Llaves armadas y mesas asignadas al instante! Ya pueden empezar a anotar.');
    }

    public function advisor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'team_count' => ['required', 'integer', 'min:2', 'max:256'],
            'tables_count' => ['required', 'integer', 'min:1', 'max:128'],
            'decks_count' => ['required', 'integer', 'min:1', 'max:128'],
            'available_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'match_minutes' => ['nullable', 'integer', 'min:5', 'max:180'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:60'],
            'min_games' => ['nullable', 'integer', 'min:1', 'max:20'],
            'priority' => ['nullable', 'in:speed,balanced,fairness'],
        ]);

        $options = $this->advisor->recommend(
            teamCount: (int) $data['team_count'],
            tablesCount: (int) $data['tables_count'],
            decksCount: (int) $data['decks_count'],
            availableMinutes: (int) ($data['available_minutes'] ?? 0),
            matchMinutes: (int) ($data['match_minutes'] ?? 30),
            breakMinutes: (int) ($data['break_minutes'] ?? 5),
            minDesiredGames: (int) ($data['min_games'] ?? 1),
            priority: (string) ($data['priority'] ?? 'balanced'),
        );

        return response()->json(['recommendations' => $options]);
    }
}
