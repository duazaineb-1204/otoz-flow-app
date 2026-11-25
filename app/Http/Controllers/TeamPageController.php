<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\TaskAssignee;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Team (PLAN.md 2.2): people by office with role, online state and current
 * work (cars they own, open tasks). Message / Assign task.
 */
class TeamPageController extends Controller
{
    public function index(): Response
    {
        $users = User::query()->whereNull('deactivated_at')->orderBy('name')->get();
        $cars = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)->whereNotNull('owner_id')
            ->selectRaw('owner_id, count(*) as n')->groupBy('owner_id')->pluck('n', 'owner_id');
        $tasks = TaskAssignee::query()->where('status', '!=', TaskAssignee::COMPLETED)
            ->whereHas('task', fn ($q) => $q->where('status', 'open'))
            ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');

        return Inertia::render('team/Index', [
            'people' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'title' => $user->title,
                'office' => $user->office,
                'admin' => (bool) $user->is_admin,
                'online' => $user->last_seen_at?->gt(now()->subMinutes(5)) ?? false,
                'cars' => (int) ($cars[$user->id] ?? 0),
                'tasks' => (int) ($tasks[$user->id] ?? 0),
            ])->values(),
        ]);
    }
}
