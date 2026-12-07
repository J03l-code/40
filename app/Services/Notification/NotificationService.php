<?php

namespace App\Services\Notification;

use App\Models\AppNotification;
use App\Models\Tournament;
use App\Models\TournamentMember;
use App\Models\User;

class NotificationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(
        User $user,
        string $type,
        string $title,
        string $body,
        ?Tournament $tournament = null,
        array $data = [],
    ): AppNotification {
        return AppNotification::query()->create([
            'tournament_id' => $tournament?->id,
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyTournamentMembers(
        Tournament $tournament,
        string $type,
        string $title,
        string $body,
        array $data = [],
        ?array $roles = null,
    ): int {
        $query = TournamentMember::query()
            ->where('tournament_id', $tournament->id)
            ->where('is_active', true);

        if ($roles !== null && $roles !== []) {
            $query->whereIn('role', $roles);
        }

        $count = 0;
        foreach ($query->get() as $member) {
            AppNotification::query()->create([
                'tournament_id' => $tournament->id,
                'user_id' => $member->user_id,
                'tournament_member_id' => $member->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);
            $count++;
        }

        return $count;
    }
}
