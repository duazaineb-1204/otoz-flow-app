<?php

namespace App\Actions\Inland;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\InlandCompany;
use App\Models\InlandRequest;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Inland request panel (PLAN.md 4.3, Inland; reference
 * InlandRequestService):
 *
 * - send: a request to an inland company; the reply is due in 24 hours
 *   (plus the local-dealer allowance). Choosing another company cancels
 *   the open request; Flow never picks one by itself.
 * - reply: the company approved.
 * - arrival: the car reached the yard; this approves the request if the
 *   reply was never recorded.
 *
 * All only while Inland is the car's current step.
 */
class InlandRequests
{
    /**
     * @param  array{inland_company_id: int, party_mode: string, sender_name?: string|null, receiver_name?: string|null, notes?: string|null}  $input
     */
    public function send(Car $car, array $input, User $user): InlandRequest
    {
        return DB::transaction(function () use ($car, $input, $user) {
            $car = $this->lockOpen($car);
            $previous = $car->inlandRequest;

            if ($previous?->isApproved() || $previous?->receiver_at !== null) {
                throw ValidationException::withMessages(['inland' => __('inland.already_approved')]);
            }

            if ($previous !== null) {
                $previous->status = InlandRequest::STATUS_CANCELLED;
                $previous->cancelled_at = now();
                $previous->save();
            }

            $company = InlandCompany::findOrFail($input['inland_company_id']);
            $separate = $input['party_mode'] === InlandRequest::MODE_SEPARATE;

            $request = $car->inlandRequests()->create([
                'inland_company_id' => $company->id,
                'party_mode' => $input['party_mode'],
                'sender_name' => $separate ? $input['sender_name'] : null,
                'receiver_name' => $separate ? $input['receiver_name'] : null,
                'channel' => $company->channel,
                'status' => InlandRequest::STATUS_PENDING,
                'notes' => $input['notes'] ?? null,
                'requested_at' => now(),
                'reply_due_at' => $this->replyDue($car),
                'requested_by' => $user->id,
            ]);

            $car->exportCert()->updateOrCreate([], ['in_land_transport' => 'in_progress']);

            $this->log($car, $user, 'inland.request', $previous?->company?->name, $company->name);

            return $request;
        });
    }

    public function reply(Car $car, User $user): InlandRequest
    {
        return DB::transaction(function () use ($car, $user) {
            $request = $this->lockOpen($car)->inlandRequest;

            if ($request === null || ! $request->awaitsReply()) {
                throw ValidationException::withMessages(['inland' => __('inland.no_request_waiting')]);
            }

            $request->markApproved();
            $this->log($car, $user, 'inland.reply', null, $request->company->name);

            return $request;
        });
    }

    public function arrival(Car $car, DateTimeInterface $receivedAt, int $yardId, User $user): InlandRequest
    {
        return DB::transaction(function () use ($car, $receivedAt, $yardId, $user) {
            $car = $this->lockOpen($car);
            $request = $car->inlandRequest;

            if ($request === null) {
                throw ValidationException::withMessages(['inland' => __('inland.send_first')]);
            }

            if (! $request->isApproved()) {
                $request->markApproved();
            }

            $request->receiver_at = $receivedAt;
            $request->save();

            $car->yard_id = $yardId;
            $car->save();

            $this->log($car, $user, 'inland.arrival', null, $car->yard()->value('name'));

            return $request;
        });
    }

    /**
     * Flip requests whose 24 hours ran out without a reply (scheduler).
     * Returns how many timed out.
     */
    public function timeOutOverdue(): int
    {
        $overdue = InlandRequest::query()
            ->where('status', InlandRequest::STATUS_PENDING)
            ->where('reply_due_at', '<=', now())
            ->with('company:id,name')
            ->get();

        foreach ($overdue as $request) {
            $request->status = InlandRequest::STATUS_TIMED_OUT;
            $request->timed_out_at = now();
            $request->save();

            $request->car->activityLogs()->create([
                'type' => ActivityLog::TYPE_INLAND,
                'stage' => StageCatalog::INLAND,
                'field' => 'inland.timeout',
                'new_value' => $request->company->name,
            ]);
        }

        return $overdue->count();
    }

    /**
     * The car, locked, while Inland is its current step.
     */
    private function lockOpen(Car $car): Car
    {
        $car = Car::query()->lockForUpdate()->with([...CarStateBuilder::RELATIONS, 'inlandRequest.company'])->findOrFail($car->id);

        $open = $car->lifecycle_status === Car::LIFECYCLE_ACTIVE
            && StageRules::for(CarStateBuilder::for($car))->status(StageCatalog::INLAND) === StageRules::STATUS_CURRENT;

        if (! $open) {
            throw ValidationException::withMessages(['inland' => __('inland.not_open')]);
        }

        return $car;
    }

    /**
     * Reply due: 24 hours, plus the local-dealer allowance (config
     * flow.lenient_deadline_extra, 0 until the business sets it).
     */
    private function replyDue(Car $car): DateTimeInterface
    {
        $due = now()->addHours(InlandRequest::REPLY_HOURS);

        if ($car->purchase_source === 'local_dealer') {
            $extra = config('flow.lenient_deadline_extra');
            $due = $due->add($extra['unit'], (int) $extra['duration']);
        }

        return $due;
    }

    private function log(Car $car, User $user, string $field, ?string $old, ?string $new): void
    {
        $car->activityLogs()->create([
            'user_id' => $user->id,
            'type' => ActivityLog::TYPE_INLAND,
            'stage' => StageCatalog::INLAND,
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
        ]);
    }
}
