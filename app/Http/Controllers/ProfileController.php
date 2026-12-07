<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserSetting;
use App\Services\Audit\AuditService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $settings = $user->settings ?? UserSetting::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['theme' => 'system', 'timezone' => config('b40.display_timezone', 'America/Guayaquil')]
        );

        $sessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function (object $row) use ($request): array {
                return [
                    'id' => $row->id,
                    'ip_address' => $row->ip_address,
                    'user_agent' => $row->user_agent,
                    'is_current' => $row->id === $request->session()->getId(),
                    'last_active' => Carbon::createFromTimestamp((int) $row->last_activity, 'UTC'),
                ];
            });

        return view('profile.edit', [
            'user' => $user,
            'settings' => $settings,
            'sessions' => $sessions,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email,'.$user->id],
            'theme' => ['required', 'in:light,dark,system'],
            'timezone' => ['required', 'timezone'],
            'sound_enabled' => ['nullable', 'boolean'],
            'reduced_motion' => ['nullable', 'boolean'],
        ]);

        $emailChanged = mb_strtolower($validated['email']) !== $user->email;

        $user->update([
            'name' => trim($validated['name']),
            'email' => mb_strtolower(trim($validated['email'])),
            'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
        ]);

        UserSetting::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'theme' => $validated['theme'],
                'timezone' => $validated['timezone'],
                'sound_enabled' => $request->boolean('sound_enabled'),
                'reduced_motion' => $request->boolean('reduced_motion'),
            ],
        );

        $this->audit->log('profile_updated', null, $user, null, User::class, $user->id, request: $request);

        return back()->with('status', 'Perfil y preferencias actualizados correctamente.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'password.confirmed' => 'La confirmación de la nueva contraseña no coincide.',
        ]);

        $user->update(['password' => $validated['password']]);

        $this->audit->log('password_changed', null, $user, null, User::class, $user->id, request: $request);

        return back()->with('status', 'Contraseña actualizada con éxito.');
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $this->audit->log('other_sessions_revoked', null, $request->user(), request: $request);

        return back()->with('status', 'Se cerraron todas las demás sesiones activas.');
    }

    public function exportPersonalData(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $payload = [
            'usuario' => $user->only(['id', 'name', 'email', 'created_at', 'last_login_at']),
            'preferencias' => $user->settings?->only(['theme', 'timezone', 'sound_enabled', 'reduced_motion']),
            'torneos_propios' => $user->ownedTournaments()->get(['id', 'name', 'access_code', 'format', 'status', 'created_at']),
            'participaciones' => $user->tournamentMemberships()->with('tournament:id,name,slug')->get(),
        ];

        return response()->streamDownload(function () use ($payload): void {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'b40-datos-personales.json', ['Content-Type' => 'application/json']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirm_delete' => ['required', 'in:ELIMINAR'],
        ], [
            'password.current_password' => 'Contraseña incorrecta.',
            'confirm_delete.in' => 'Escribe ELIMINAR para confirmar la eliminación de tu cuenta.',
        ]);

        /** @var User $user */
        $user = $request->user();

        $this->audit->log('account_deleted', null, $user, null, User::class, $user->id, request: $request);

        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Tu cuenta ha sido eliminada de forma segura.');
    }
}
