<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        string $action,
        ?Tournament $tournament = null,
        ?User $actor = null,
        ?string $actorName = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?Request $request = null,
    ): ActivityLog {
        $req = $request ?? request();

        return ActivityLog::query()->create([
            'tournament_id' => $tournament?->id,
            'user_id' => $actor?->id,
            'actor_name' => $actorName ?? $actor?->name ?? 'Sistema',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'created_at' => now()->utc(),
        ]);
    }
}
