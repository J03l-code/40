<?php

use App\Http\Controllers\Admin\SuperAdminController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BracketController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScorerController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\TournamentWizardController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/reglamento-cuarenta', [HomeController::class, 'rulesGuide'])->name('rules.guide');
Route::get('/privacidad', [HomeController::class, 'privacy'])->name('privacy');
Route::get('/terminos', [HomeController::class, 'terms'])->name('terms');
Route::get('/manifest.webmanifest', [HomeController::class, 'manifest'])->name('pwa.manifest');
Route::view('/offline', 'public.offline')->name('pwa.offline');

// Join & Recovery
Route::get('/unirse', [JoinController::class, 'showJoinForm'])->name('join.form');
Route::post('/unirse', [JoinController::class, 'joinByCode'])->middleware('throttle:join')->name('join.submit');
Route::get('/recuperar', [JoinController::class, 'showRecoverGuest'])->name('guest.recover.form');
Route::post('/recuperar', [JoinController::class, 'recoverGuestTournament'])->middleware('throttle:join')->name('guest.recover.submit');

// Authentication
Route::middleware('guest')->group(function (): void {
    Route::get('/iniciar-sesion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/iniciar-sesion', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.submit');
    Route::get('/registrarse', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registrarse', [AuthController::class, 'register'])->middleware('throttle:login')->name('register.submit');
    Route::get('/recuperar-contrasena', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/recuperar-contrasena', [AuthController::class, 'sendResetLink'])->middleware('throttle:login')->name('password.email');
    Route::get('/restablecer-contrasena/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/restablecer-contrasena', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/cerrar-sesion', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/verificar-correo/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware(['auth', 'signed'])->name('verification.verify');
Route::post('/verificar-correo/reenviar', [AuthController::class, 'resendVerification'])->middleware(['auth', 'throttle:6,1'])->name('verification.send');

// Authenticated Dashboard & Profile
Route::middleware('auth')->group(function (): void {
    Route::get('/panel', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/perfil/contrasena', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/perfil/sesiones/revocar', [ProfileController::class, 'revokeOtherSessions'])->name('profile.sessions.revoke');
    Route::get('/perfil/exportar', [ProfileController::class, 'exportPersonalData'])->name('profile.export');
    Route::delete('/perfil', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Tournament Creation Wizard (supports authenticated users AND quick guest mode)
Route::prefix('/torneos')->group(function (): void {
    Route::get('/crear', [TournamentWizardController::class, 'create'])->name('tournaments.create');
    Route::get('/rapido', [TournamentWizardController::class, 'create'])->name('tournaments.quick');
    Route::post('/crear', [TournamentWizardController::class, 'storeStep1'])->name('tournaments.store');
    Route::post('/configuracion-rapida', [TournamentWizardController::class, 'quickLaunch'])->name('tournaments.quick-launch');
    Route::post('/asistente-formato', [TournamentWizardController::class, 'advisor'])->name('tournaments.advisor');

    Route::prefix('/{tournament}')->group(function (): void {
        // Wizard steps
        Route::get('/configurar/{step?}', [TournamentWizardController::class, 'editStep'])
            ->whereNumber('step')
            ->name('tournaments.wizard.step');
        Route::post('/configurar/{step}', [TournamentWizardController::class, 'updateStep'])
            ->whereNumber('step')
            ->name('tournaments.wizard.update');
        Route::post('/lanzar', [TournamentWizardController::class, 'confirmAndLaunch'])->name('tournaments.launch');
        Route::post('/lanzar-rapido', [TournamentWizardController::class, 'quickLaunchExisting'])->name('tournaments.quick-launch-existing');

        // Invitation link acceptance
        Route::get('/invitacion/{token}', [JoinController::class, 'acceptInvitation'])->name('invitations.accept');

        // Core tournament views
        Route::get('/', [TournamentController::class, 'show'])->name('tournaments.show');
        Route::get('/llaves', [TournamentController::class, 'brackets'])->name('tournaments.brackets');
        Route::get('/resultados', [TournamentController::class, 'live'])->name('tournaments.results');
        Route::get('/en-vivo', [TournamentController::class, 'live'])->name('tournaments.live');
        Route::get('/pantalla-gigante', [TournamentController::class, 'bigScreen'])->name('tournaments.big-screen');
        Route::get('/estadisticas', [TournamentController::class, 'stats'])->name('tournaments.stats');
        Route::get('/campeon', [TournamentController::class, 'champion'])->name('tournaments.champion');
        Route::get('/compartir', [TournamentController::class, 'share'])->name('tournaments.share');
        Route::get('/auditoria', [TournamentController::class, 'auditView'])->name('tournaments.audit');

        // Teams
        Route::post('/parejas', [TeamController::class, 'store'])->name('teams.store');
        Route::post('/parejas/importar', [TeamController::class, 'import'])->name('teams.import');
        Route::delete('/parejas/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

        // Brackets & Smart Editor
        Route::post('/llaves/regenerar', [BracketController::class, 'regenerate'])->name('brackets.regenerate');
        Route::post('/llaves/reorganizar/vista-previa', [BracketController::class, 'previewLockReorganization'])->name('brackets.reorganize.preview');
        Route::post('/llaves/reorganizar', [BracketController::class, 'applyLockReorganization'])->name('brackets.reorganize.apply');
        Route::post('/llaves/intercambiar', [BracketController::class, 'swap'])->name('brackets.swap');

        // Tables & Scheduling
        Route::post('/mesas', [TableController::class, 'store'])->name('tables.store');
        Route::patch('/mesas/{table}/estado', [TableController::class, 'updateStatus'])->name('tables.status');
        Route::post('/mesas/asignar', [TableController::class, 'assignMatch'])->name('tables.assign');
        Route::post('/mesas/auto-asignar', [TableController::class, 'autoAssign'])->name('tables.auto-assign');

        // Digital Scoreboard
        Route::get('/partidas/{match}/anotar', [ScorerController::class, 'show'])->name('scorer.show');
        Route::post('/partidas/{match}/anotar', [ScorerController::class, 'record'])->middleware('throttle:scoring')->name('scorer.record');
        Route::post('/partidas/{match}/resultado-final', [ScorerController::class, 'recordFinal'])->name('scorer.final');
        Route::post('/partidas/{match}/ganador-rapido', [ScorerController::class, 'quickWinner'])->name('scorer.quick-winner');
        Route::post('/partidas/{match}/deshacer', [ScorerController::class, 'undo'])->middleware('throttle:scoring')->name('scorer.undo');
        Route::post('/partidas/{match}/confirmar', [ScorerController::class, 'confirm'])->name('scorer.confirm');
        Route::post('/partidas/{match}/corregir', [ScorerController::class, 'correct'])->name('scorer.correct');

        // Invitations, Snapshots, Incidents & Lifecycle
        Route::post('/invitaciones', [TournamentController::class, 'createInvitation'])->name('invitations.store');
        Route::delete('/invitaciones/{invitation}', [TournamentController::class, 'revokeInvitation'])->name('invitations.revoke');
        Route::post('/respaldos', [TournamentController::class, 'createSnapshot'])->name('snapshots.store');
        Route::post('/respaldos/{snapshot}/restaurar', [TournamentController::class, 'restoreSnapshot'])->name('snapshots.restore');
        Route::post('/incidencias', [TournamentController::class, 'storeIncident'])->name('incidents.store');
        Route::post('/duplicar', [TournamentController::class, 'duplicate'])->middleware('auth')->name('tournaments.duplicate');
        Route::post('/archivar', [TournamentController::class, 'archive'])->name('tournaments.archive');
        Route::delete('/', [TournamentController::class, 'destroy'])->name('tournaments.destroy');

        // Exports
        Route::get('/exportar/csv', [ExportController::class, 'csv'])->name('exports.csv');
        Route::get('/exportar/excel', [ExportController::class, 'xlsx'])->name('exports.xlsx');
        Route::get('/exportar/pdf', [ExportController::class, 'pdfSummary'])->name('exports.pdf');
        Route::get('/exportar/certificado/{place?}', [ExportController::class, 'certificatePdf'])->name('exports.certificate');
        Route::get('/imprimir', [ExportController::class, 'printable'])->name('exports.printable');
    });
});

// Superadmin Panel
Route::middleware(['auth', 'superadmin'])->prefix('/admin')->name('admin.')->group(function (): void {
    Route::get('/', [SuperAdminController::class, 'index'])->name('index');
    Route::post('/usuarios/{user}/suspension', [SuperAdminController::class, 'toggleUserSuspension'])->name('users.suspension');
    Route::post('/incidencias/{incident}', [SuperAdminController::class, 'resolveIncident'])->name('incidents.resolve');
    Route::post('/configuracion', [SuperAdminController::class, 'updateSettings'])->name('settings.update');
});
