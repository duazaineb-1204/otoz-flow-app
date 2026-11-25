<?php

namespace App\Services\Flow\Query;

use App\Models\Car;
use App\Models\InlandRequest;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use App\Support\WorkingDays;
use Illuminate\Support\Collection;

/**
 * The Board (design `board()`): every active car as a card, in the stage
 * the rules put it in, with its age, late flag, blockers, progress and next
 * action. Filters (text, late, blocked, mine, office, stage) run in the
 * browser on this list.
 *
 * Late (PLAN.md C4): more working days in the stage than its target.
 */
final class BoardQuery
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function cards(User $viewer): Collection
    {
        $today = now();

        return Car::query()
            ->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->with([
                ...CarStateBuilder::RELATIONS,
                'make:id,name', 'carModel:id,name', 'destinationCountry:id,name',
                'destinationPort:id,name', 'dealer:id,name', 'owner:id,name', 'inlandRequest.company:id,name',
            ])
            ->get()
            ->map(function (Car $car) use ($viewer, $today) {
                $rules = StageRules::for(CarStateBuilder::for($car));
                $stage = StageCatalog::get($rules->currentStage() ?? StageCatalog::COMPLETED);
                $days = WorkingDays::between($car->stage_entered_at ?? $car->created_at, $today);
                $blockers = $rules->blockers($stage->key);

                return [
                    'id' => $car->id,
                    'folderNo' => $car->folder_no,
                    'year' => $car->registration_year,
                    'make' => $car->make?->name,
                    'model' => $car->carModel?->name,
                    'chassisNo' => $car->chassis_no,
                    'destination' => $car->destinationPort?->name ?? $car->destinationCountry?->name,
                    'country' => $car->destinationCountry?->name,
                    'dealer' => $car->dealer?->name,
                    'stage' => $stage->key,
                    'days' => $days,
                    'target' => $stage->targetWorkingDays,
                    'late' => $days > $stage->targetWorkingDays,
                    'blockers' => $blockers,
                    'progress' => $rules->progress($stage->key),
                    'next' => self::nextAction($rules, $stage->key, $blockers),
                    'owner' => $car->owner ? ['id' => $car->owner->id, 'name' => $car->owner->name] : null,
                    'mine' => $car->owner_id === $viewer->id,
                    // Design board card: source, company and request pill at Inland.
                    'inland' => $stage->key === StageCatalog::INLAND ? [
                        'source' => $car->purchase_source,
                        'company' => $car->inlandRequest?->company?->name,
                        'status' => InlandRequest::progressOf($car->inlandRequest),
                        'overdue' => $car->inlandRequest?->isOverdue() ?? false,
                    ] : null,
                ];
            })
            ->sortByDesc('days')
            ->values();
    }

    /**
     * What to do next: the first blocker, else the first missing item (and
     * how many more), else complete the stage.
     *
     * @param  list<string>  $blockers
     * @return array{type: 'blocker'|'missing'|'complete', key: string, more: int}
     */
    private static function nextAction(StageRules $rules, string $stage, array $blockers): array
    {
        if ($blockers !== []) {
            return ['type' => 'blocker', 'key' => $blockers[0], 'more' => 0];
        }

        $missing = $rules->missing($stage);

        if ($missing !== []) {
            return ['type' => 'missing', 'key' => $missing[0], 'more' => count($missing) - 1];
        }

        return ['type' => 'complete', 'key' => $stage, 'more' => 0];
    }
}
