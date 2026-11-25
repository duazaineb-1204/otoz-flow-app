<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Services\Flow\Query\BoardQuery;
use App\Support\StageCatalog;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Today (PLAN.md 2.2; design `#today`): greeting and summary, critical
 * alerts, tiles (late cars, waiting on others, your Intercom, Finance
 * chase), and the cards Needs you today, Your Intercom, Waiting on
 * others, Leaving port this week.
 */
class TodayController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $cards = BoardQuery::cards($user);
        $mine = $cards->where('mine', true);
        // Mine first; when I own nothing, the team's late or blocked cars.
        $needsYou = ($mine->isNotEmpty() ? $mine : $cards)
            ->filter(fn (array $car) => $car['late'] || $car['blockers'] !== [])
            ->take(8)->values();

        $taskRow = fn (Task $task) => TaskController::row($task);
        $load = ['car:id,folder_no,make_id,car_model_id', 'car.make:id,name', 'car.carModel:id,name', 'creator:id,name', 'assignees.user:id,name'];

        $myTasks = Task::query()->where('status', Task::OPEN)
            ->whereHas('assignees', fn ($q) => $q->where('user_id', $user->id)->where('status', '!=', TaskAssignee::COMPLETED))
            ->with($load)->orderBy('due_on')->limit(20)->get()->map($taskRow)->values();

        $waiting = Task::query()->where('status', Task::OPEN)->where('assigned_by', $user->id)
            ->with($load)->orderBy('due_on')->limit(20)->get()->map($taskRow)->values();

        $today = now(config('flow.timezone'))->toDateString();
        $leaving = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->whereHas('forwarder', fn ($q) => $q->whereBetween('etd', [$today, now(config('flow.timezone'))->addDays(7)->toDateString()]))
            ->with(['forwarder:id,car_id,vessel_name,etd,eta', 'destinationPort:id,name', 'make:id,name', 'carModel:id,name'])
            ->get()->sortBy(fn (Car $car) => $car->forwarder->etd)
            ->map(fn (Car $car) => [
                'id' => $car->id,
                'folderNo' => $car->folder_no,
                'title' => trim(($car->make?->name ?? '').' '.($car->carModel?->name ?? '')),
                'vessel' => $car->forwarder->vessel_name,
                'etd' => $car->forwarder->etd?->format('Y-m-d'),
                'port' => $car->destinationPort?->name,
            ])->values();

        $financeChase = $cards->where('stage', StageCatalog::FINANCE)->count();

        return Inertia::render('Dashboard', [
            'summary' => [
                'cars' => $cards->count(),
                'late' => $cards->where('late', true)->count(),
                'blocked' => $cards->filter(fn (array $car) => $car['blockers'] !== [])->count(),
                'waiting' => $waiting->count(),
                'intercom' => $myTasks->count(),
                'financeChase' => $financeChase,
            ],
            'needsYou' => $needsYou,
            'myTasks' => $myTasks,
            'waiting' => $waiting,
            'leaving' => $leaving,
            'critical' => $user->unreadNotifications()->latest()->limit(20)->get()
                ->filter(fn (DatabaseNotification $n) => ($n->data['level'] ?? null) === 'critical')
                ->take(3)
                ->map(fn (DatabaseNotification $n) => ['id' => $n->id, ...$n->data])->values(),
        ]);
    }
}
