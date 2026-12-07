<?php

namespace App\Http\Controllers;

use App\Enums\MatchStatus;
use App\Enums\TournamentRole;
use App\Enums\TournamentStatus;
use App\Models\Incident;
use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentMatch;
use App\Models\TournamentSnapshot;
use App\Services\Audit\AuditService;
use App\Services\Security\TournamentPermissionService;
use App\Services\Sharing\QrCodeService;
use App\Services\Tournament\MatchScheduler;
use App\Services\Tournament\TournamentRecoveryService;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TournamentController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly MatchScheduler $scheduler,
        private readonly QrCodeService $qrCode,
        private readonly TournamentService $tournamentService,
        private readonly TournamentRecoveryService $recovery,
        private readonly AuditService $audit,
    ) {}

    public function show(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403, 'Este torneo es privado. Ingresa con un enlace o código de invitación autorizado.');
        }

        $tournament->load([
            'activeRule',
            'teams.players',
            'tables.assignedJudge',
            'rounds.matches.teamA',
            'rounds.matches.teamB',
            'rounds.matches.winner',
            'rounds.matches.table',
            'standings.team',
            'championTeam.players',
            'runnerUpTeam.players',
            'thirdPlaceTeam.players',
        ]);

        $member = $this->permissions->resolveMember($tournament, $request->user(), $request);
        $activeMatches = $tournament->matches->whereIn('status', [MatchStatus::InProgress, MatchStatus::AwaitingConfirmation]);
        $eligibleNext = $this->scheduler->eligibleNextMatches($tournament);
        $suggestedNext = $this->scheduler->suggestNextMatch($tournament);

        return view('tournaments.show', [
            'tournament' => $tournament,
            'member' => $member,
            'activeMatches' => $activeMatches,
            'eligibleNext' => $eligibleNext,
            'suggestedNext' => $suggestedNext,
            'simultaneousLimit' => $this->scheduler->effectiveSimultaneousLimit($tournament),
            'shareUrl' => route('tournaments.show', $tournament),
            'qrSvg' => $this->qrCode->svg(route('tournaments.show', $tournament), 160),
        ]);
    }

    public function brackets(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'stages.groups.teams',
            'stages.rounds.matches.teamA',
            'stages.rounds.matches.teamB',
            'stages.rounds.matches.winner',
            'stages.rounds.matches.table',
            'teams',
            'tables',
        ]);

        $member = $this->permissions->resolveMember($tournament, $request->user(), $request);

        return view('tournaments.brackets', [
            'tournament' => $tournament,
            'member' => $member,
        ]);
    }

    public function live(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'teams',
            'tables',
            'matches.teamA',
            'matches.teamB',
            'matches.table',
            'matches.round',
            'matches.games',
            'standings.team',
            'championTeam',
        ]);

        return view('tournaments.live', [
            'tournament' => $tournament,
            'member' => $this->permissions->resolveMember($tournament, $request->user(), $request),
        ]);
    }

    public function bigScreen(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'tables',
            'matches.teamA',
            'matches.teamB',
            'matches.table',
            'matches.round',
            'matches.games',
            'standings.team',
            'championTeam.players',
            'runnerUpTeam.players',
        ]);

        return view('tournaments.big-screen', [
            'tournament' => $tournament,
            'qrSvg' => $this->qrCode->svg(route('tournaments.live', $tournament), 130),
        ]);
    }

    public function stats(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'standings.team.players',
            'standings.group',
            'matches.games',
            'matches.teamA',
            'matches.teamB',
        ]);

        $zapateros = $tournament->matches->flatMap->games->where('is_zapatero', true)->count();

        return view('tournaments.stats', [
            'tournament' => $tournament,
            'zapaterosCount' => $zapateros,
            'member' => $this->permissions->resolveMember($tournament, $request->user(), $request),
        ]);
    }

    public function champion(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'championTeam.players',
            'runnerUpTeam.players',
            'thirdPlaceTeam.players',
            'standings.team',
            'matches',
        ]);

        return view('tournaments.champion', [
            'tournament' => $tournament,
            'member' => $this->permissions->resolveMember($tournament, $request->user(), $request),
        ]);
    }

    public function share(Request $request, Tournament $tournament): View
    {
        $member = $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $tournament->load(['invitations', 'tables', 'members.user']);

        return view('tournaments.share', [
            'tournament' => $tournament,
            'member' => $member,
            'publicUrl' => route('tournaments.show', $tournament),
            'liveUrl' => route('tournaments.live', $tournament),
            'bigScreenUrl' => route('tournaments.big-screen', $tournament),
            'publicQrSvg' => $this->qrCode->svg(route('tournaments.show', $tournament), 220),
            'bigScreenQrSvg' => $this->qrCode->svg(route('tournaments.big-screen', $tournament), 160),
        ]);
    }

    public function createInvitation(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_members', $request->user(), null, $request);

        $validated = $request->validate([
            'role' => ['required', 'in:co_organizer,judge,participant,spectator'],
            'label' => ['nullable', 'string', 'max:120'],
            'expires_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:500'],
            'assigned_table_ids' => ['nullable', 'array'],
            'assigned_table_ids.*' => ['integer'],
        ]);

        $rawToken = Str::random(32);
        $shortCode = 'INV-'.strtoupper(Str::random(6));
        while (TournamentInvitation::query()->where('short_code', $shortCode)->exists()) {
            $shortCode = 'INV-'.strtoupper(Str::random(6));
        }

        $role = TournamentRole::from($validated['role']);

        $invite = TournamentInvitation::query()->create([
            'tournament_id' => $tournament->id,
            'created_by' => $request->user()?->id,
            'token_hash' => hash('sha256', $rawToken),
            'short_code' => $shortCode,
            'role' => $role,
            'permissions' => $role->defaultPermissions(),
            'assigned_table_ids' => $validated['assigned_table_ids'] ?? null,
            'label' => $validated['label'] ?? $role->label(),
            'max_uses' => $validated['max_uses'] ?? null,
            'expires_at' => ! empty($validated['expires_hours']) ? now()->utc()->addHours((int) $validated['expires_hours']) : null,
        ]);

        $inviteUrl = route('invitations.accept', ['tournament' => $tournament, 'token' => $rawToken]);

        $this->audit->log(
            action: 'invitation_created',
            tournament: $tournament,
            actor: $request->user(),
            subjectType: TournamentInvitation::class,
            subjectId: $invite->id,
            newValues: ['role' => $role->value, 'short_code' => $shortCode],
        );

        return back()
            ->with('status', "Invitación creada ({$shortCode}). Comparte el enlace de forma segura.")
            ->with('created_invite_url', $inviteUrl)
            ->with('created_invite_code', $shortCode)
            ->with('created_invite_qr', $this->qrCode->svg($inviteUrl, 180));
    }

    public function revokeInvitation(Request $request, Tournament $tournament, TournamentInvitation $invitation): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_members', $request->user(), null, $request);

        if ($invitation->tournament_id !== $tournament->id) {
            abort(404);
        }

        $invitation->update(['revoked_at' => now()->utc()]);

        return back()->with('status', "Invitación {$invitation->short_code} revocada.");
    }

    public function auditView(Request $request, Tournament $tournament): View
    {
        $member = $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $logs = $tournament->activityLogs()->latest('id')->paginate(30);
        $snapshots = $tournament->snapshots()->take(15)->get();

        return view('tournaments.audit', [
            'tournament' => $tournament,
            'member' => $member,
            'logs' => $logs,
            'snapshots' => $snapshots,
        ]);
    }

    public function createSnapshot(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $this->recovery->createSnapshot($tournament, 'manual_backup', $request->user());

        return back()->with('status', 'Copia de respaldo del estado actual guardada con verificación SHA-256.');
    }

    public function restoreSnapshot(Request $request, Tournament $tournament, TournamentSnapshot $snapshot): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $this->recovery->restoreSnapshot($tournament, $snapshot, $request->user());

        return back()->with('status', "Estado del campeonato restaurado desde la versión #{$snapshot->version}.");
    }

    public function storeIncident(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'report_incidents', $request->user(), null, $request);

        $validated = $request->validate([
            'match_id' => ['nullable', 'integer'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'category' => ['required', 'in:score_dispute,rule_question,abuse_report,technical,other'],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $matchId = null;
        if (! empty($validated['match_id'])) {
            $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->find((int) $validated['match_id']);
            $matchId = $match?->id;
        }

        Incident::query()->create([
            'tournament_id' => $tournament->id,
            'match_id' => $matchId,
            'reported_by_user_id' => $request->user()?->id,
            'severity' => $validated['severity'],
            'category' => $validated['category'],
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'status' => 'open',
        ]);

        return back()->with('status', 'Incidencia registrada para revisión.');
    }

    public function duplicate(Request $request, Tournament $tournament): RedirectResponse
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $copy = $this->tournamentService->duplicateConfiguration($tournament, $request->user());

        return redirect()->route('tournaments.wizard.step', [$copy, 2])
            ->with('status', 'Configuración duplicada en un nuevo torneo. Ahora registra las parejas.');
    }

    public function archive(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'archive_tournament', $request->user(), null, $request);

        $tournament->update([
            'status' => TournamentStatus::Archived,
            'archived_at' => now()->utc(),
        ]);

        return redirect()->route('dashboard')->with('status', 'Torneo archivado correctamente.');
    }

    public function destroy(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'delete_tournament', $request->user(), null, $request);

        $tournament->delete();

        return redirect()->route('dashboard')->with('status', 'Torneo eliminado.');
    }
}
