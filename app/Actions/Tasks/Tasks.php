<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Support\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Intercom tasks (PLAN.md 4.7; reference CommunicationTask services):
 *
 * - create: a deadline and at least one assignee; done when any (or
 *   every) assignee completes it.
 * - receive / complete: an assignee marks it received before completing
 *   it, with a remark.
 * - update (deadline, assignees) and delete: the creator only.
 * - completeDocumentTasks: uploading the requested document completes
 *   the car's open document tasks.
 */
class Tasks
{
    /**
     * @param  array{car_id?: int|null, title: string, type: string, description?: string|null, required_document_type?: string|null, completion_rule: string, due_on: string, assignees: list<int>}  $input
     */
    public function create(array $input, User $user): Task
    {
        return DB::transaction(function () use ($input, $user) {
            $task = Task::query()->create([
                'car_id' => $input['car_id'] ?? null,
                'title' => $input['title'],
                'type' => $input['type'],
                'description' => $input['description'] ?? null,
                'required_document_type' => $input['type'] === 'document' ? ($input['required_document_type'] ?? null) : null,
                'assigned_by' => $user->id,
                'completion_rule' => $input['completion_rule'],
                'due_on' => $input['due_on'],
                'status' => Task::OPEN,
            ]);

            foreach (array_unique($input['assignees']) as $id) {
                $task->assignees()->create(['user_id' => $id, 'status' => TaskAssignee::PENDING]);
            }

            $task->events()->create(['user_id' => $user->id, 'event' => 'created']);

            Alerts::send('task_assigned', FlowAlert::INFO, 'task', $task->car_id, $task->car?->folder_no, [
                'user' => $user->name, 'number' => $task->number(), 'title' => $task->title,
            ], Alerts::users(array_values(array_unique($input['assignees']))), except: $user);

            return $task;
        });
    }

    public function receive(Task $task, User $user): void
    {
        $assignee = $this->assignee($task, $user);

        if ($assignee->status !== TaskAssignee::PENDING) {
            throw ValidationException::withMessages(['task' => __('tasks.already_received')]);
        }

        $assignee->forceFill(['status' => TaskAssignee::RECEIVED, 'received_at' => now()])->save();
        $task->events()->create(['user_id' => $user->id, 'event' => 'received']);
    }

    public function complete(Task $task, User $user, ?string $note): void
    {
        DB::transaction(function () use ($task, $user, $note) {
            $assignee = $this->assignee($task, $user);

            if ($assignee->status !== TaskAssignee::RECEIVED) {
                throw ValidationException::withMessages(['task' => __('tasks.receive_first')]);
            }

            $assignee->forceFill(['status' => TaskAssignee::COMPLETED, 'completed_at' => now(), 'note' => $note])->save();
            $task->events()->create(['user_id' => $user->id, 'event' => 'completed', 'note' => $note]);

            $this->closeIfDone($task);
        });
    }

    /**
     * @param  array{due_on?: string, assignees?: list<int>}  $input
     */
    public function update(Task $task, array $input, User $user): void
    {
        $this->creatorOnly($task, $user);

        DB::transaction(function () use ($task, $input, $user) {
            if (isset($input['due_on'])) {
                $task->forceFill(['due_on' => $input['due_on']])->save();
                $task->events()->create(['user_id' => $user->id, 'event' => 'deadline', 'note' => $input['due_on']]);
            }

            if (isset($input['assignees'])) {
                $keep = array_unique($input['assignees']);
                $task->assignees()->whereNotIn('user_id', $keep)->delete();

                foreach ($keep as $id) {
                    $task->assignees()->firstOrCreate(['user_id' => $id], ['status' => TaskAssignee::PENDING]);
                }

                $task->events()->create(['user_id' => $user->id, 'event' => 'reassigned']);
                $this->closeIfDone($task);
            }
        });
    }

    public function delete(Task $task, User $user): void
    {
        $this->creatorOnly($task, $user);
        $task->delete();
    }

    /**
     * Uploading `$type` for a car completes its open document tasks that
     * asked for it. Returns how many were completed.
     */
    public function completeDocumentTasks(int $carId, string $type, User $user): int
    {
        $tasks = Task::query()->where('car_id', $carId)->where('status', Task::OPEN)
            ->where('type', 'document')->where('required_document_type', $type)->get();

        foreach ($tasks as $task) {
            $task->assignees()->where('status', '!=', TaskAssignee::COMPLETED)
                ->update(['status' => TaskAssignee::COMPLETED, 'completed_at' => now()]);
            $task->forceFill(['status' => Task::COMPLETED, 'completed_at' => now()])->save();
            $task->events()->create(['user_id' => $user->id, 'event' => 'document_uploaded', 'note' => $type]);
        }

        return $tasks->count();
    }

    private function closeIfDone(Task $task): void
    {
        $assignees = $task->assignees()->get();
        $done = $assignees->where('status', TaskAssignee::COMPLETED);

        $complete = $task->completion_rule === Task::RULE_EVERY
            ? $assignees->isNotEmpty() && $done->count() === $assignees->count()
            : $done->isNotEmpty();

        if ($complete && $task->isOpen()) {
            $task->forceFill(['status' => Task::COMPLETED, 'completed_at' => now()])->save();
        }
    }

    private function assignee(Task $task, User $user): TaskAssignee
    {
        $assignee = $task->assignees()->where('user_id', $user->id)->first();

        if ($assignee === null || ! $task->isOpen()) {
            throw ValidationException::withMessages(['task' => __('tasks.not_yours')]);
        }

        return $assignee;
    }

    private function creatorOnly(Task $task, User $user): void
    {
        if ($task->assigned_by !== $user->id) {
            abort(403, __('tasks.creator_only'));
        }
    }
}
