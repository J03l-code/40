<?php

namespace Tests\Feature;

use App\Enums\TournamentVisibility;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Tournament\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_route_protection_and_suspension_and_private_tournaments(): void
    {
        $user = User::factory()->create(['is_superadmin' => false]);
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($user)->get(route('admin.index'))->assertStatus(403);
        $this->actingAs($admin)->get(route('admin.index'))->assertOk();

        // Suspend regular user
        $this->actingAs($admin)->post(route('admin.users.suspension', $user), ['reason' => 'Prueba']);
        $user->refresh();
        $this->assertTrue($user->is_suspended);

        // Suspended user is blocked & logged out
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));

        // Private tournament cannot be viewed by strangers or public join code alone
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        $privateT = $tService->createTournament([
            'name' => 'Torneo Privado',
            'visibility' => TournamentVisibility::Private,
        ], $admin)['tournament'];

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('tournaments.show', $privateT))->assertStatus(403);
    }

    public function test_quick_guest_tournament_recovery_and_account_linking(): void
    {
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        $res = $tService->createTournament(['name' => 'Torneo Rápido Barrial'], null);
        $tournament = $res['tournament'];
        $token = $res['guest_recovery_token'];

        $this->assertNotNull($token);
        $this->assertNull($tournament->owner_user_id);

        // User registers and recovers + links the quick tournament
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('guest.recover.submit'), [
            'access_code' => $tournament->access_code,
            'recovery_token' => $token,
        ])->assertRedirect(route('tournaments.show', $tournament));

        $this->assertSame($user->id, $tournament->fresh()->owner_user_id);
        $this->assertNull($tournament->fresh()->guest_token_hash);
    }

    public function test_spanish_validation_messages_render_cleanly(): void
    {
        $res = $this->post('/registrarse', [
            'name' => 'A',
            'email' => 'test@b40.ec',
            'password' => 'abc',
            'password_confirmation' => 'abc',
            'terms' => '1',
        ]);

        $res->assertSessionHasErrors(['name', 'password']);
        $errors = session('errors')->all();
        foreach ($errors as $msg) {
            $this->assertStringNotContainsString('validation.', $msg);
        }
    }

    public function test_guest_can_register_more_than_three_pairs_in_same_session(): void
    {
        $this->post(route('tournaments.store'), [
            'name' => 'Torneo Invitado 6 Parejas',
            'visibility' => 'public',
        ])->assertRedirect();

        $tournament = Tournament::query()->latest('id')->firstOrFail();

        for ($i = 1; $i <= 6; $i++) {
            $this->post(route('teams.store', $tournament), [
                'player_1' => "Jugador {$i}A",
                'player_2' => "Jugador {$i}B",
            ])->assertRedirect();
        }

        $this->assertSame(6, $tournament->teams()->count());
    }
}
