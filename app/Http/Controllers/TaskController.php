<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\Tasks;
use App\Models\Car;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\User;
use App\Support\DocumentCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Intercom page and the New task dialog.
 */
class TaskController extends Controller
{
    public function __construct(private Tasks $tasks) {}

    /**
     * Open tasks, and the last 100 completed ones; the page splits them
     * into To-do, Assigned by me, All open and Completed.
     */
    public function index(): Response
    {
        $load = fn ($query) => $query->with(['car:id,folder_no,make_id,car_model_id', 'car.make:id,name', 'car.carModel:id,name', 'creator:id,name', 'assignees.user:id,name']);

        $tasks = $load(Task::query()->where('status', Task::OPEN)->orderBy('due_on'))->get()
            ->concat($load(Task::query()->where('status', Task::COMPLETED)->latest('completed_at')->limit(100))->get());

        return Inertia::render('intercom/Index', [
            'tasks' => $tasks->map(fn (Task $task) => self::row($task))->values(),
        ]);
    }

    /**
     * What the New task dialog offers (JSON: it opens from any page).
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'people' => User::query()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name']),
            'cars' => Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)->orderByDesc('id')
                ->get(['id', 'folder_no'])->map(fn (Car $car) => ['id' => $car->id, 'label' => $car->folder_no]),
            'types' => Task::TYPES,
            'documents' => DocumentCatalog::types(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'car_id' => ['nullable', 'integer', Rule::exists('cars', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(Task::TYPES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'required_document_type' => ['nullable', Rule::in(DocumentCatalog::types())],
            'completion_rule' => ['required', Rule::in([Task::RULE_ANY, Task::RULE_EVERY])],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('flow.timezone'))->toDateString()],
            'assignees' => ['required', 'array', 'min:1', 'max:20'],
            'assignees.*' => ['integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
        ]);

        $task = $this->tasks->create($validated, $request->user());

        return back()->with('toast', ['key' => 'tasks.toast.created', 'params' => ['number' => $task->number()]]);
    }

    public function receive(Request $request, Task $task): RedirectResponse
    {
        $this->tasks->receive($task, $request->user());

        return back();
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $this->tasks->complete($task, $request->user(), $validated['note'] ?? null);

        return back()->with('toast', ['key' => 'tasks.toast.completed', 'params' => ['number' => $task->number()]]);
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $validated = $request->validate([
            'due_on' => ['sometimes', 'date_format:Y-m-d'],
            'assignees' => ['sometimes', 'array', 'min:1', 'max:20'],
            'assignees.*' => ['integer', Rule::exists('users', 'id')->whereNull('deactivated_at')],
        ]);

        $this->tasks->update($task, $validated, $request->user());

        return back();
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->tasks->delete($task, $request->user());

        return back()->with('toast', ['key' => 'tasks.toast.deleted', 'params' => ['number' => $task->number()]]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(Task $task): array
    {
        return [
            'id' => $task->id,
            'number' => $task->number(),
            'title' => $task->title,
            'type' => $task->type,
            'description' => $task->description,
            'requiredDocument' => $task->required_document_type,
            'rule' => $task->completion_rule,
            'dueOn' => $task->due_on->format('Y-m-d'),
            'status' => $task->status,
            'createdAt' => $task->created_at->toIso8601String(),
            'createdBy' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'car' => $task->car ? [
                'id' => $task->car->id,
                'folderNo' => $task->car->folder_no,
                'title' => trim(($task->car->make?->name ?? '').' '.($task->car->carModel?->name ?? '')),
            ] : null,
            'assignees' => $task->assignees->map(fn (TaskAssignee $a) => [
                'userId' => $a->user_id,
                'name' => $a->user?->name,
                'status' => $a->status,
                'note' => $a->note,
            ])->values(),
        ];
    }
}
