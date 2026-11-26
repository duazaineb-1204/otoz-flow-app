<?php

namespace App\Services\Copilot;

use App\Models\Alarm;
use App\Models\Car;
use App\Models\Task;
use App\Support\StageCatalog;
use Illuminate\Support\Str;

/**
 * Copilot (PLAN.md 2.2): a rule-based, read-only helper. It matches the
 * question to a lookup, reads the data and answers with a translation key,
 * its values and the trail of what it looked up. It never changes anything.
 */
final class Copilot
{
    /**
     * @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null}
     */
    public function ask(string $question, ?Car $car = null): array
    {
        $text = Str::lower($question);
        $car ??= $this->findCar($question);

        return match (true) {
            $car !== null => $this->car($car),
            Str::contains($text, ['task', 'todo', 'タスク']) => $this->tasks(),
            Str::contains($text, ['stuck', 'late', 'overdue', 'alarm', '遅れ', 'アラーム']) => $this->stuck(),
            Str::contains($text, ['pay', 'unpaid', 'finance', '入金', '支払']) => $this->unpaid(),
            Str::contains($text, ['stage', 'how many', 'count', 'pipeline', 'summar', '台数', 'ステージ', 'パイプライン', '要約']) => $this->stages(),
            default => ['key' => 'unknown', 'params' => [], 'trail' => [], 'carId' => null],
        };
    }

    private function findCar(string $question): ?Car
    {
        preg_match_all('/[A-Za-z0-9-]{4,}/', $question, $m);
        $tokens = array_values(array_filter($m[0], fn (string $t) => preg_match('/\d/', $t)));

        return $tokens === [] ? null : Car::query()
            ->where(fn ($q) => $q->whereIn('folder_no', $tokens)->orWhereIn('lot_no', $tokens)->orWhereIn('chassis_no', $tokens))
            ->first();
    }

    /** @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null} */
    private function car(Car $car): array
    {
        $alarms = Alarm::query()->where('car_id', $car->id)->where('status', Alarm::TRIGGERED)->count();

        return [
            'key' => 'car',
            'params' => [
                'folder' => $car->folder_no,
                'stage' => StageCatalog::forNumber((int) $car->current_stage)->key,
                'days' => (int) ($car->stage_entered_at?->diffInDays(now()) ?? 0),
                'alarms' => $alarms,
                'lifecycle' => $car->lifecycle_status,
            ],
            'trail' => ['car', 'stage', 'alarms'],
            'carId' => $car->id,
        ];
    }

    /** @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null} */
    private function stuck(): array
    {
        $cars = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->whereIn('id', Alarm::query()->where('status', Alarm::TRIGGERED)->select('car_id'))
            ->orderBy('stage_entered_at')->limit(5)->pluck('folder_no');

        return ['key' => 'stuck', 'params' => ['count' => $cars->count(), 'cars' => $cars->implode(', ')], 'trail' => ['alarms', 'cars'], 'carId' => null];
    }

    /** @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null} */
    private function unpaid(): array
    {
        $count = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->whereDoesntHave('finance', fn ($q) => $q->where('payment_status', 'fully_paid'))->count();

        return ['key' => 'unpaid', 'params' => ['count' => $count], 'trail' => ['finance'], 'carId' => null];
    }

    /** @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null} */
    private function tasks(): array
    {
        $count = Task::query()->where('status', Task::OPEN)->whereDate('due_on', '<', today())->count();

        return ['key' => 'tasks', 'params' => ['count' => $count], 'trail' => ['tasks'], 'carId' => null];
    }

    /** @return array{key: string, params: array<string, scalar|null>, trail: list<string>, carId: int|null} */
    private function stages(): array
    {
        $counts = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->selectRaw('current_stage, count(*) as n')->groupBy('current_stage')->pluck('n', 'current_stage');
        $busiest = $counts->sortDesc()->keys()->first();

        return ['key' => 'stages', 'params' => [
            'count' => (int) $counts->sum(),
            'stage' => $busiest === null ? null : StageCatalog::forNumber((int) $busiest)->key,
            'n' => (int) ($counts->max() ?? 0),
        ], 'trail' => ['cars', 'stage'], 'carId' => null];
    }
}
