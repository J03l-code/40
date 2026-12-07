<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
use App\Models\AppNotification;
use App\Models\Tournament;
use App\Models\TournamentMember;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $statusFilter = (string) $request->query('estado', '');
        $formatFilter = (string) $request->query('formato', '');

        $memberTournamentIds = TournamentMember::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->pluck('tournament_id')
            ->all();

        $baseQuery = Tournament::query()
            ->with(['championTeam', 'activeRule'])
            ->withCount('teams')
            ->where(function ($q) use ($user, $memberTournamentIds): void {
                $q->where('owner_user_id', $user->id);
                if ($memberTournamentIds !== []) {
                    $q->orWhereIn('id', $memberTournamentIds);
                }
            });

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('access_code', 'like', "%{$search}%")
                    ->orWhere('venue', 'like', "%{$search}%");
            });
        }

        if ($statusFilter !== '') {
            $baseQuery->where('status', $statusFilter);
        }

        if ($formatFilter !== '') {
            $baseQuery->where('format', $formatFilter);
        }

        $all = $baseQuery->latest('updated_at')->get();

        $grouped = [
            'active' => $all->whereIn('status', [TournamentStatus::InProgress, TournamentStatus::Paused])->values(),
            'pending' => $all->whereIn('status', [TournamentStatus::Draft, TournamentStatus::Ready])->values(),
            'completed' => $all->where('status', TournamentStatus::Completed)->values(),
            'archived' => $all->where('status', TournamentStatus::Archived)->values(),
        ];

        $collaborating = $all->filter(fn (Tournament $t): bool => $t->owner_user_id !== $user->id)->values();

        $notifications = AppNotification::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->take(8)
            ->get();

        $stats = [
            'total' => $all->count(),
            'active' => $grouped['active']->count(),
            'completed' => $grouped['completed']->count(),
            'teams_managed' => $all->where('owner_user_id', $user->id)->sum('teams_count'),
        ];

        return view('dashboard.index', [
            'tournaments' => $all,
            'grouped' => $grouped,
            'collaborating' => $collaborating,
            'notifications' => $notifications,
            'stats' => $stats,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'formatFilter' => $formatFilter,
        ]);
    }
}
