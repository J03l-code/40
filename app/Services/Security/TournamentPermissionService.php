<?php

namespace App\Services\Security;

use App\Enums\TournamentRole;
use App\Enums\TournamentVisibility;
use App\Models\Tournament;
use App\Models\TournamentInvitation;
use App\Models\TournamentMatch;
use App\Models\TournamentMember;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class TournamentPermissionService
{
    public function resolveMember(Tournament $tournament, ?User $user, ?Request $request = null): ?TournamentMember
    {
        if ($user !== null) {
            if ($tournament->owner_user_id === $user->id) {
                $existing = TournamentMember::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('user_id', $user->id)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }

                return new TournamentMember([
                    'tournament_id' => $tournament->id,
                    'user_id' => $user->id,
                    'display_name' => $user->name,
                    'role' => TournamentRole::Owner,
                    'permissions' => TournamentRole::Owner->defaultPermissions(),
                    'is_active' => true,
                ]);
            }

            $member = TournamentMember::query()
                ->where('tournament_id', $tournament->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first();

            if ($member !== null) {
                return $member;
            }
        }

        $req = $request ?? request();
        if ($req === null) {
            return null;
        }

        // Check guest owner session token for quick-mode tournaments
        $guestTokens = (array) $req->session()->get('b40_guest_tournaments', []);
        if (isset($guestTokens[$tournament->id]) && $tournament->guest_token_hash !== null) {
            $hash = hash('sha256', (string) $guestTokens[$tournament->id]);
            if (hash_equals($tournament->guest_token_hash, $hash)) {
                return new TournamentMember([
                    'tournament_id' => $tournament->id,
                    'display_name' => 'Organizador Rápido',
                    'role' => TournamentRole::Owner,
                    'permissions' => TournamentRole::Owner->defaultPermissions(),
                    'is_active' => true,
                ]);
            }
        }

        // Check active invitation token stored in session (or Authorization/X-Invitation-Token header)
        $rawInvite = $req->header('X-B40-Invite') ?: $req->session()->get("b40_invite_{$tournament->id}");
        if (is_string($rawInvite) && $rawInvite !== '') {
            $inviteHash = hash('sha256', $rawInvite);
            $invite = TournamentInvitation::query()
                ->where('tournament_id', $tournament->id)
                ->where('token_hash', $inviteHash)
                ->first();

            if ($invite !== null && $invite->isValid()) {
                return new TournamentMember([
                    'tournament_id' => $tournament->id,
                    'display_name' => $invite->label ?: $invite->role->label(),
                    'role' => $invite->role,
                    'permissions' => $invite->permissions ?? $invite->role->defaultPermissions(),
                    'assigned_table_ids' => $invite->assigned_table_ids,
                    'is_active' => true,
                ]);
            }
        }

        // Also check short-code invitation id stored in signed Laravel session
        $inviteId = $req->session()->get("b40_invite_id_{$tournament->id}");
        if ($inviteId !== null) {
            $invite = TournamentInvitation::query()
                ->where('tournament_id', $tournament->id)
                ->where('id', (int) $inviteId)
                ->first();

            if ($invite !== null && $invite->isValid()) {
                return new TournamentMember([
                    'tournament_id' => $tournament->id,
                    'display_name' => $invite->label ?: $invite->role->label(),
                    'role' => $invite->role,
                    'permissions' => $invite->permissions ?? $invite->role->defaultPermissions(),
                    'assigned_table_ids' => $invite->assigned_table_ids,
                    'is_active' => true,
                ]);
            }
        }

        return null;
    }

    public function canView(Tournament $tournament, ?User $user = null, ?Request $request = null): bool
    {
        if ($user?->is_superadmin) {
            return true;
        }

        if ($tournament->visibility === TournamentVisibility::Public) {
            return true;
        }

        if ($this->resolveMember($tournament, $user, $request) !== null) {
            return true;
        }

        if ($tournament->visibility === TournamentVisibility::Unlisted) {
            $req = $request ?? request();
            $unlocked = (array) $req?->session()->get('b40_unlocked_tournaments', []);

            return in_array($tournament->id, $unlocked, true);
        }

        return false;
    }

    public function hasPermission(
        Tournament $tournament,
        string $permission,
        ?User $user = null,
        ?TournamentMatch $match = null,
        ?Request $request = null,
    ): bool {
        if ($user?->is_suspended) {
            return false;
        }

        if ($user?->is_superadmin) {
            return true;
        }

        $member = $this->resolveMember($tournament, $user, $request);
        if ($member === null || ! $member->hasPermission($permission)) {
            return false;
        }

        // Verify match belongs unequivocally to this tournament (IDOR protection)
        if ($match !== null && $match->tournament_id !== $tournament->id) {
            return false;
        }

        // Table-scoped judge restriction when assigned_table_ids is specified
        if (
            $match !== null
            && $member->role === TournamentRole::Judge
            && is_array($member->assigned_table_ids)
            && $member->assigned_table_ids !== []
            && in_array($permission, ['score_matches', 'confirm_results'], true)
        ) {
            if ($match->table_id === null || ! in_array($match->table_id, $member->assigned_table_ids, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(
        Tournament $tournament,
        string $permission,
        ?User $user = null,
        ?TournamentMatch $match = null,
        ?Request $request = null,
    ): TournamentMember {
        if (! $this->hasPermission($tournament, $permission, $user, $match, $request)) {
            $msg = $tournament->guest_token_hash !== null && $user === null
                ? 'Tu sesión de organizador rápido expiró o cambió. Recupera tu torneo en /recuperar con tu código y clave privada.'
                : 'No cuentas con permisos suficientes para realizar esta acción en este torneo.';

            throw new AuthorizationException($msg);
        }

        return $this->resolveMember($tournament, $user, $request) ?? new TournamentMember([
            'tournament_id' => $tournament->id,
            'user_id' => $user?->id,
            'display_name' => $user?->name ?? 'Superadministrador',
            'role' => TournamentRole::Owner,
            'permissions' => TournamentRole::Owner->defaultPermissions(),
            'is_active' => true,
        ]);
    }
}
