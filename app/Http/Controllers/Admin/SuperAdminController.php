<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\Incident;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $metrics = [
            'users_total' => User::query()->count(),
            'users_active_7d' => User::query()->where('last_login_at', '>=', now()->subDays(7))->count(),
            'tournaments_total' => Tournament::query()->count(),
            'tournaments_in_progress' => Tournament::query()->where('status', TournamentStatus::InProgress)->count(),
            'tournaments_completed' => Tournament::query()->where('status', TournamentStatus::Completed)->count(),
            'teams_total' => Team::query()->count(),
            'matches_completed' => TournamentMatch::query()->where('status', 'completed')->count(),
            'open_incidents' => Incident::query()->where('status', 'open')->count(),
        ];

        $users = User::query()->latest('id')->take(25)->get();
        $tournaments = Tournament::query()->with('owner')->withCount('teams')->latest('id')->take(25)->get();
        $incidents = Incident::query()->with(['tournament', 'reporter'])->latest('id')->take(25)->get();
        $logs = ActivityLog::query()->latest('id')->take(40)->get();

        $settings = [
            'brand_name' => b40_setting('brand_name', config('b40.brand.name', 'B40')),
            'brand_slogan' => b40_setting('brand_slogan', config('b40.brand.slogan')),
            'max_teams' => b40_setting('max_teams', config('b40.limits.max_teams', 256)),
            'maintenance_mode' => (bool) b40_setting('maintenance_mode', false),
            'maintenance_message' => b40_setting('maintenance_message', 'Estamos realizando mantenimiento programado en B40.'),
        ];

        return view('admin.index', [
            'metrics' => $metrics,
            'users' => $users,
            'tournaments' => $tournaments,
            'incidents' => $incidents,
            'logs' => $logs,
            'settings' => $settings,
        ]);
    }

    public function toggleUserSuspension(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['admin' => 'No puedes suspender tu propia cuenta.']);
        }

        $newState = ! $user->is_suspended;
        $user->update([
            'is_suspended' => $newState,
            'suspended_at' => $newState ? now()->utc() : null,
            'suspended_reason' => $newState ? (string) $request->input('reason', 'Suspendido por administración') : null,
        ]);

        $this->audit->log(
            action: $newState ? 'admin_user_suspended' : 'admin_user_reactivated',
            actor: $request->user(),
            subjectType: User::class,
            subjectId: $user->id,
            reason: (string) $request->input('reason', ''),
            request: $request,
        );

        return back()->with('status', $newState ? "Cuenta de {$user->name} suspendida." : "Cuenta de {$user->name} reactivada.");
    }

    public function resolveIncident(Request $request, Incident $incident): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:investigating,resolved,dismissed'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $incident->update([
            'status' => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'] ?? null,
            'resolved_by_user_id' => $request->user()->id,
            'resolved_at' => in_array($validated['status'], ['resolved', 'dismissed'], true) ? now()->utc() : null,
        ]);

        $this->audit->log(
            action: 'admin_incident_updated',
            tournament: $incident->tournament,
            actor: $request->user(),
            subjectType: Incident::class,
            subjectId: $incident->id,
            newValues: $validated,
            request: $request,
        );

        return back()->with('status', 'Incidencia actualizada.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'brand_name' => ['required', 'string', 'min:2', 'max:40'],
            'brand_slogan' => ['required', 'string', 'min:4', 'max:160'],
            'max_teams' => ['required', 'integer', 'min:4', 'max:512'],
            'maintenance_mode' => ['nullable', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
        ]);

        AppSetting::setValue('brand_name', $validated['brand_name'], 'string', 'branding', null, $request->user()->id);
        AppSetting::setValue('brand_slogan', $validated['brand_slogan'], 'string', 'branding', null, $request->user()->id);
        AppSetting::setValue('max_teams', (int) $validated['max_teams'], 'integer', 'limits', null, $request->user()->id);
        AppSetting::setValue('maintenance_mode', $request->boolean('maintenance_mode'), 'boolean', 'system', null, $request->user()->id);
        AppSetting::setValue('maintenance_message', $validated['maintenance_message'] ?? '', 'string', 'system', null, $request->user()->id);

        $this->audit->log(
            action: 'admin_settings_updated',
            actor: $request->user(),
            newValues: $validated,
            request: $request,
        );

        return back()->with('status', 'Configuración global actualizada.');
    }
}
