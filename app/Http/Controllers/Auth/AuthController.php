<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Audit\AuditService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'El correo electrónico no tiene un formato válido.',
            'password.required' => 'Ingresa tu contraseña.',
        ]);

        $user = User::query()->where('email', mb_strtolower($credentials['email']))->first();
        if ($user !== null && $user->is_suspended) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Esta cuenta se encuentra suspendida. Contacta al administrador.',
            ]);
        }

        if (! Auth::attempt([
            'email' => mb_strtolower($credentials['email']),
            'password' => $credentials['password'],
        ], $request->boolean('remember'))) {
            $this->audit->log(
                action: 'auth_login_failed',
                actorName: $credentials['email'],
                newValues: ['email' => $credentials['email']],
                request: $request,
            );

            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Las credenciales ingresadas no son correctas.',
            ]);
        }

        $request->session()->regenerate();
        /** @var User $authUser */
        $authUser = Auth::user();
        $authUser->update(['last_login_at' => now()->utc()]);

        $this->audit->log(
            action: 'auth_login_success',
            actor: $authUser,
            subjectType: User::class,
            subjectId: $authUser->id,
            request: $request,
        );

        return redirect()->intended(route('dashboard'));
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'terms' => ['accepted'],
        ], [
            'name.required' => 'Ingresa tu nombre completo o apodo.',
            'email.required' => 'Ingresa un correo electrónico.',
            'email.unique' => 'Este correo electrónico ya está registrado.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'terms.accepted' => 'Debes aceptar los términos de uso y la política de privacidad.',
        ]);

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => mb_strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'accepted_terms_at' => now()->utc(),
            'last_login_at' => now()->utc(),
        ]);

        UserSetting::query()->create([
            'user_id' => $user->id,
            'theme' => 'system',
            'timezone' => config('b40.display_timezone', 'America/Guayaquil'),
            'sound_enabled' => false,
            'reduced_motion' => false,
            'locale' => 'es',
        ]);

        try {
            event(new Registered($user));
        } catch (\Throwable) {
            // Do not block registration if mail transport is unconfigured locally
        }

        Auth::login($user);
        $request->session()->regenerate();

        $this->audit->log(
            action: 'auth_registered',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
        );

        return redirect()->route('dashboard')->with('status', '¡Bienvenido a B40! Tu cuenta ha sido creada.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user !== null) {
            $this->audit->log(
                action: 'auth_logout',
                actor: $user,
                subjectType: User::class,
                subjectId: $user->id,
                request: $request,
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Sesión cerrada correctamente.');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => mb_strtolower((string) $request->input('email'))]);

        return back()->with('status', 'Si el correo existe en B40, recibirás instrucciones para restablecer tu contraseña.');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Contraseña restablecida. Ya puedes iniciar sesión.');
        }

        return back()->withErrors(['email' => 'El enlace de recuperación es inválido o ha expirado.']);
    }

    public function verifyEmail(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Enlace de verificación inválido.');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->route('dashboard')->with('status', 'Correo electrónico verificado correctamente.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user !== null && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Enlace de verificación reenviado (si el correo saliente está configurado).');
    }
}
