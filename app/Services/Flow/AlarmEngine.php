<?php

namespace App\Services\Flow;

use App\Models\Alarm;
use App\Models\Car;
use App\Models\InlandRequest;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Notifications\FlowAlert;
use App\Support\Alerts;
use App\Support\CertificateExpiry;
use App\Support\DocumentCatalog;
use App\Support\StageCatalog as S;
use App\Support\WorkingDays;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The alarm scheduler (PLAN.md 4.5; reference FlowAlarmService and its
 * friends), run every 15 minutes by flow:process-alarms. Each alarm is
 * worked out afresh from the car (or task); a milestone already alerted
 * is never sent again, and an alarm whose problem is gone is resolved.
 *
 * | Alarm                     | Fires                                                  |
 * | auction_sheet_missing     | 12h after purchase                                     |
 * | auction_invoice_missing   | 24h after purchase                                     |
 * | auction_invoice_payment   | 24h after the invoice is uploaded, until paid           |
 * | inland_request_missing    | 24h after Inland opens without a request               |
 * | inland_reply              | when the request times out                             |
 * | yard_photos               | 5 and 8 working days after arrival; 10 and 13 critical  |
 * | consignee_missing         | 7 days after purchase, then weekly                     |
 * | certificate_expiry        | 7, 5, 3, 2, 1 days before the EC / IC expires           |
 * | document_receipt          | when a courier dispatch is due to have arrived         |
 * | missing_documents         | 24h, 2d, 5d, 7d after a stage completes without them    |
 * | important_documents       | at once (EC, AD from Export Cert; ED from Forwarder)    |
 * | task_deadline             | 4, 2, 1 days before, on the day, 1 day overdue          |
 */
final class AlarmEngine
{
    /** @var list<array{key: string, car: Car|null, type: string, milestone: string, level: string, kind: string, params: array<string, scalar|null>, to: list<int>|null}> */
    private array $found = [];

    public function __construct(private CarbonInterface $now) {}

    /**
     * Run every alarm once. Returns how many alerts went out.
     */
    public static function process(?CarbonInterface $now = null): int
    {
        $engine = new self($now ?? now());

        Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE)
            ->with([...CarStateBuilder::RELATIONS, 'documents:id,car_id,type,created_at', 'dispatches', 'inlandRequest'])
            ->each(fn (Car $car) => $engine->car($car));
        Task::query()->where('status', Task::OPEN)->with('assignees')->each(fn (Task $task) => $engine->task($task));

        // Alarms of cars that closed are cancelled (PLAN.md 4.4).
        Alarm::query()->whereIn('status', [Alarm::PENDING, Alarm::TRIGGERED])
            ->whereHas('car', fn ($q) => $q->where('lifecycle_status', '!=', Car::LIFECYCLE_ACTIVE), '>=', 1)
            ->update(['status' => Alarm::CANCELLED, 'resolved_at' => $engine->now]);

        return $engine->deliver();
    }

    private function car(Car $car): void
    {
        $rules = StageRules::for(CarStateBuilder::for($car));
        $has = fn (string $type) => $car->documents->contains('type', $type);
        $purchased = $car->purchase_date ? Carbon::parse($car->purchase_date->format('Y-m-d'), config('flow.timezone')) : null;
        $completedAt = fn (string $stage) => $car->completions->firstWhere('stage', $stage)?->completed_at;

        if ($purchased && ! $has('auction_sheet') && $this->now->gte($purchased->copy()->addHours(12))) {
            $this->add($car, 'auction_sheet_missing', 'due', FlowAlert::WARNING);
        }

        if ($purchased && ! $has('auction_invoice') && $this->now->gte($purchased->copy()->addHours(24))) {
            $this->add($car, 'auction_invoice_missing', 'due', FlowAlert::WARNING);
        }

        $invoice = $car->documents->where('type', 'auction_invoice')->sortBy('created_at')->first();
        if ($invoice && $car->carSale?->auction_payment !== 'invoice_paid' && $this->now->gte($invoice->created_at->copy()->addHours(24))) {
            $this->add($car, 'auction_invoice_payment', 'due', FlowAlert::WARNING);
        }

        $dataEntryDone = $completedAt(S::DATA_ENTRY);
        if ($rules->status(S::INLAND) === StageRules::STATUS_CURRENT && $car->inlandRequest === null
            && $dataEntryDone && $this->now->gte($dataEntryDone->copy()->addHours(24))) {
            $this->add($car, 'inland_request_missing', 'due', FlowAlert::WARNING);
        }

        if ($car->inlandRequest?->status === InlandRequest::STATUS_TIMED_OUT) {
            $this->add($car, 'inland_reply', 'request:'.$car->inlandRequest->id, FlowAlert::WARNING,
                ['company' => $car->inlandRequest->company?->name]);
        }

        $arrived = $car->inlandRequest?->receiver_at ?? $completedAt(S::INLAND);
        if ($arrived && ! $has('yard_pictures')) {
            $days = WorkingDays::between($arrived, $this->now);
            foreach ([13, 10, 8, 5] as $step) {
                if ($days >= $step) {
                    $this->add($car, 'yard_photos', (string) $step, $step >= 10 ? FlowAlert::CRITICAL : FlowAlert::WARNING, ['days' => $step]);
                    break;
                }
            }
        }

        if ($purchased && blank($car->forwarder?->consignee_name) && $rules->status(S::FORWARDER) !== StageRules::STATUS_DONE) {
            $days = (int) $purchased->diffInDays($this->now, false);
            if ($days >= 7) {
                $this->add($car, 'consignee_missing', 'week:'.intdiv($days - 7, 7), FlowAlert::WARNING);
            }
        }

        foreach (['ec' => $car->exportCert?->ec_expiry_date, 'ic' => $car->inspection?->ic_expiry_date] as $certificate => $date) {
            $left = CertificateExpiry::daysLeft($date, $this->now);
            if ($left === null || $left > max(CertificateExpiry::reminderDays())) {
                continue;
            }
            $milestone = $left < 0 ? 'expired' : (string) min(array_filter(CertificateExpiry::reminderDays(), fn (int $d) => $d >= $left) ?: [0]);
            $this->add($car, "{$certificate}_expiry", $milestone, $left <= 1 ? FlowAlert::CRITICAL : FlowAlert::WARNING,
                ['days' => max($left, 0), 'certificate' => $certificate], type: 'certificate_expiry');
        }

        foreach ($car->dispatches as $dispatch) {
            if ($dispatch->isCourier() && ! $dispatch->isReceived() && $dispatch->expected_by
                && $this->now->copy()->setTimezone(config('flow.timezone'))->toDateString() >= $dispatch->expected_by->format('Y-m-d')) {
                $this->add($car, "dispatch_receipt:{$dispatch->id}", $dispatch->expected_by->format('Y-m-d'), FlowAlert::WARNING,
                    ['tracking' => $dispatch->tracking_no], type: 'document_receipt');
            }
        }

        foreach ($car->completions as $completion) {
            $missing = $rules->missingDocuments($completion->stage);
            if ($missing === [] || $completion->completed_at === null) {
                continue;
            }
            $hours = $completion->completed_at->diffInHours($this->now, false);
            $step = collect(['7d' => 168, '5d' => 120, '2d' => 48, '24h' => 24])->first(fn (int $h) => $hours >= $h);
            if ($step !== null) {
                $milestone = array_search($step, ['7d' => 168, '5d' => 120, '2d' => 48, '24h' => 24], true);
                $this->add($car, "missing_documents:{$completion->stage}", $milestone, FlowAlert::WARNING,
                    ['stage' => $completion->stage, 'documents' => implode(',', $missing)], type: 'missing_documents');
            }
        }

        foreach (DocumentCatalog::importantFrom() as $type => $stage) {
            $notApplicable = match ($type) {
                'auction_document' => (bool) $car->exportCert?->ad_not_applicable,
                'export_certificate' => (bool) $car->exportCert?->ec_not_applicable,
                default => false,
            };
            if ($rules->status($stage) !== StageRules::STATUS_LOCKED && ! $has($type) && ! $notApplicable) {
                $this->add($car, "important:{$type}", 'now', FlowAlert::CRITICAL, ['document' => $type], type: 'important_documents');
            }
        }
    }

    private function task(Task $task): void
    {
        $today = Carbon::parse($this->now->copy()->setTimezone(config('flow.timezone'))->toDateString());
        $days = (int) $today->diffInDays(Carbon::parse($task->due_on->format('Y-m-d')), false);

        if (! in_array($days, [4, 2, 1, 0, -1], true)) {
            return;
        }

        $to = $task->assignees->where('status', '!=', TaskAssignee::COMPLETED)->pluck('user_id')->all();

        if ($to !== []) {
            $this->found[] = [
                'key' => "task:{$task->id}:deadline", 'car' => null, 'carId' => $task->car_id, 'type' => 'task_deadline',
                'milestone' => (string) $days, 'level' => $days < 0 ? FlowAlert::WARNING : FlowAlert::INFO, 'kind' => 'task',
                'params' => ['number' => $task->number(), 'title' => $task->title, 'days' => $days], 'to' => $to,
            ];
        }
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    private function add(Car $car, string $alarm, string $milestone, string $level, array $params = [], ?string $type = null): void
    {
        $this->found[] = [
            'key' => "car:{$car->id}:{$alarm}", 'car' => $car, 'carId' => $car->id, 'type' => $type ?? $alarm,
            'milestone' => $milestone, 'level' => $level, 'kind' => 'deadline', 'params' => $params, 'to' => null,
        ];
    }

    private function deliver(): int
    {
        $sent = 0;
        $keys = [];

        foreach ($this->found as $finding) {
            $keys[] = $finding['key'];
            $alarm = Alarm::query()->firstOrCreate(['key' => $finding['key']], [
                'car_id' => $finding['carId'], 'type' => $finding['type'], 'status' => Alarm::PENDING, 'sent' => [],
            ]);

            if (in_array($finding['milestone'], $alarm->sent ?? [], true)) {
                continue;
            }

            Alerts::send(
                $finding['type'], $finding['level'], $finding['kind'], $finding['carId'],
                $finding['car']?->folder_no ?? Car::query()->whereKey($finding['carId'])->value('folder_no'),
                $finding['params'],
                $finding['to'] === null ? null : Alerts::users($finding['to']),
            );

            $alarm->forceFill([
                'status' => Alarm::TRIGGERED,
                'sent' => [...($alarm->sent ?? []), $finding['milestone']],
                'triggered_at' => $this->now,
                'resolved_at' => null,
            ])->save();
            $sent++;
        }

        // Watched before but not found now: the problem is gone.
        Alarm::query()->whereIn('status', [Alarm::PENDING, Alarm::TRIGGERED])->whereNotIn('key', $keys)
            ->update(['status' => Alarm::RESOLVED, 'resolved_at' => $this->now]);

        return $sent;
    }
}
