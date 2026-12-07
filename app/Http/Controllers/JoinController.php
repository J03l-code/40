<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentMember;
use App\Services\Audit\AuditService;
use App\Services\Tournament\TournamentRecoveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JoinController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly TournamentRecoveryService $recovery,
    ) {}

    public function showJoinForm(Request $request): View
    {
        return view('public.join', [
            'prefillCode' => (string) $request->query('codigo', ''),
        ]);
    }

    public function joinByCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:4', 'max:64'],
        ], [
            'code.required' => 'Ingresa el código del campeonato o código de invitación.',
        ]);

        $raw = strtoupper(trim($validated['code']));

        // 1. Check tournament access_code (read-only access!)
        $tournament = Tournament::query()->where('access_code', $raw)->first();
        if ($tournament !== null) {
            $unlocked = (array) $request->session()->get('b40_unlocked_tournaments', []);
            if (! in_array($tournament->id, $unlocked, true)) {
                $unlocked[] = $tournament->id;
                $request->session()->put('b40_unlocked_tournaments', $unlocked);
            }

            return redirect()->route('tournaments.show', $tournament)
                ->with('status', "Accediste a \"{$tournament->name}\" en modo lectura.");
        }

        // 2. Check invitation short_code
        $invite = TournamentInvitation::query()->where('short_code', $raw)->first();
        if ($invite !== null) {
            return $this->consumeInvitation($request, $invite);
        }

        return back()->withInput()->withErrors([
            'code' => 'No se encontró ningún torneo o invitación vigente con ese código.',
        ]);
    }

    public function acceptInvitation(Request $request, Tournament $tournament, string $token): RedirectResponse
    {
        $hash = hash('sha256', $token);
        $invite = TournamentInvitation::query()
            ->where('tournament_id', $tournament->id)
            ->where('token_hash', $hash)
            ->first();

        if ($invite === null || ! $invite->isValid()) {
            return redirect()->route('join.form')->withErrors([
                'code' => 'Esta invitación ha expirado, fue revocada o alcanzó su límite de usos.',
            ]);
        }

        return $this->consumeInvitation($request, $invite, $token);
    }

    private function consumeInvitation(Request $request, TournamentInvitation $invite, ?string $rawToken = null): RedirectResponse
    {
        if (! $invite->isValid()) {
            return redirect()->route('join.form')->withErrors([
                'code' => 'Esta invitación ha expirado, fue revocada o alcanzó su límite de usos.',
            ]);
        }

        $tournament = $invite->tournament;
        $user = $request->user();

        if ($user !== null) {
            TournamentMember::query()->updateOrCreate(
                ['tournament_id' => $tournament->id, 'user_id' => $user->id],
                [
                    'display_name' => $user->name,
                    'role' => $invite->role,
                    'permissions' => $invite->permissions ?? $invite->role->defaultPermissions(),
                    'assigned_table_ids' => $invite->assigned_table_ids,
                    'is_active' => true,
                ],
            );
        } else {
            // Store raw token or short-lived session marker for guest scorer/spectator access
            if ($rawToken !== null) {
                $request->session()->put("b40_invite_{$tournament->id}", $rawToken);
            } else {
                // Generate ephemeral token hash match? Store a signed session entry via invite id
                $request->session()->put("b40_invite_id_{$tournament->id}", $invite->id);
            }
        }

        // Also unlock viewing for private/unlisted tournaments
        $unlocked = (array) $request->session()->get('b40_unlocked_tournaments', []);
        if (! in_array($tournament->id, $unlocked, true)) {
            $unlocked[] = $tournament->id;
            $request->session()->put('b40_unlocked_tournaments', $unlocked);
        }

        $invite->increment('uses_count');

        $this->audit->log(
            action: 'invitation_accepted',
            tournament: $tournament,
            actor: $user,
            actorName: $user?->name ?? 'Invitado ('.$invite->role->label().')',
            subjectType: TournamentInvitation::class,
            subjectId: $invite->id,
            newValues: ['role' => $invite->role->value],
            request: $request,
        );

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', "Invitación aceptada con rol: {$invite->role->label()}.");
    }

    public function showRecoverGuest(): View
    {
        return view('public.recover-guest');
    }

    public function recoverGuestTournament(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'access_code' => ['required', 'string'],
            'recovery_token' => ['required', 'string'],
        ]);

        $tournament = Tournament::query()
            ->where('access_code', strtoupper(trim($validated['access_code'])))
            ->first();

        $token = trim($validated['recovery_token']);

        if (
            $tournament === null
            || $tournament->guest_token_hash === null
            || ! hash_equals($tournament->guest_token_hash, hash('sha256', $token))
        ) {
            return back()->withInput()->withErrors([
                'recovery_token' => 'El código del torneo o la clave privada de recuperación no coinciden.',
            ]);
        }

        if ($request->user() !== null) {
            $this->recovery->linkGuestTournamentToUser($tournament, $request->user(), $token);

            return redirect()->route('tournaments.show', $tournament)
                ->with('status', 'Torneo recuperado y vinculado permanentemente a tu cuenta.');
        }

        $guestTokens = (array) $request->session()->get('b40_guest_tournaments', []);
        $guestTokens[$tournament->id] = $token;
        $request->session()->put('b40_guest_tournaments', $guestTokens);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', 'Acceso de organizador rápido restaurado en este dispositivo.');
    }
}
