<?php

namespace Database\Seeders;

use App\Actions\Cars\CompleteStage;
use App\Actions\Cars\CreateCar;
use App\Actions\Cars\Lifecycle;
use App\Actions\Comments\PostComment;
use App\Actions\Dispatch\DocumentDispatches;
use App\Actions\Documents\Documents;
use App\Actions\Finance\PaymentReversals;
use App\Actions\Finance\SetPaymentByHand;
use App\Actions\Inland\InlandRequests;
use App\Actions\Tasks\Tasks;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\DocumentDispatch;
use App\Models\InlandCompany;
use App\Models\InlandRequest;
use App\Models\InspectionCompany;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\User;
use App\Models\Yard;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageFields;
use App\Services\Flow\StageRules;
use App\Support\StageCatalog as S;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Demo data for local use (PLAN.md step 37): the design's fictional team
 * and 40 sample cars. Each car is walked through its stages with the app's
 * own actions (inland request, payment, dispatch, documents, completion),
 * on dates in the past, so every drawer shows a believable history. All
 * names come from the design file; nothing comes from the shared database.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Runs once: it stops if the sample cars already exist.
 */
class DemoSeeder extends Seeder
{
    /** Design TEAM: name, title, office. */
    private const TEAM = [
        ['Dua Zaineb', 'Operations lead', 'pakistan'],
        ['Aiko Sato', 'Export Cert (Japan)', 'japan'],
        ['Kenji Mori', 'Purchasing & Data Entry', 'japan'],
        ['Yui Tanaka', 'Inland & yard', 'japan'],
        ['Ahmed Raza', 'Export Cert (Pakistan)', 'pakistan'],
        ['Sara Malik', 'Forwarder desk', 'pakistan'],
        ['Bilal Khan', 'Finance', 'pakistan'],
        ['Hina Qureshi', 'Docs & BL', 'pakistan'],
    ];

    /** Who works each stage (index into TEAM), as in the design. */
    private const OWNER = [
        S::CAR_SALE => 2, S::DATA_ENTRY => 2, S::INLAND => 3, S::EXPORT_CERT => 1, S::INSP_SHIP => 2,
        S::FORWARDER => 5, S::FINANCE => 6, S::BL_RELEASE => 7, S::DOCS_DISPATCH => 7, S::ACCESSORIES => 3, S::COMPLETED => 0,
    ];

    /** Design DEALERS with the country each serves. */
    private const DEALERS = [
        'Rehan Motors' => 'Pakistan', 'Karachi Auto Hub' => 'Pakistan', 'Mombasa Trade' => 'Kenya',
        'Kingston Cars' => 'Jamaica', 'Nairobi Autos' => 'Kenya', 'Basseterre Motors' => 'Saint Kitts and Nevis',
        'Dar Auto Link' => 'Tanzania', 'Southampton Imports' => 'United Kingdom',
    ];

    private const AUCTIONS = ['USS Tokyo', 'USS Nagoya', 'TAA Kinki', 'HAA Kobe', 'JU Aichi', 'iAuc'];

    private const DESTS = ['Pakistan', 'Pakistan', 'Pakistan', 'Kenya', 'Kenya', 'Jamaica', 'Tanzania', 'United Kingdom', 'Saint Kitts and Nevis', 'Pakistan'];

    private const VESSELS = ['Morning Celine', 'Glovis Summit', 'Hoegh Trigger', 'Dream Diamond', 'Trans Future 5'];

    private const CONSIGNEES = ['Imran Siddiqui', 'Grace Wanjiru', 'Andre Campbell', 'Joseph Mwita', 'Oliver Bennett', 'Keisha Liburd', 'Faisal Butt'];

    /** Board order (the design's positions; Inland is position 2). */
    private const POSITIONS = [
        S::CAR_SALE, S::DATA_ENTRY, S::INLAND, S::EXPORT_CERT, S::INSP_SHIP, S::FORWARDER,
        S::FINANCE, S::BL_RELEASE, S::DOCS_DISPATCH, S::ACCESSORIES, S::COMPLETED,
    ];

    /** Design DIST: board position of the first 30 cars. */
    private const DIST = [0, 0, 0, 1, 1, 2, 2, 3, 3, 3, 3, 3, 3, 3, 4, 4, 5, 5, 5, 6, 6, 6, 6, 6, 7, 7, 8, 9, 10, 10];

    /** Design lifecycle examples for cars 32-39: what happens, board position, reason. */
    private const SPECIAL = [
        32 => ['cancel', 1, 'Customer withdrew'],
        33 => ['cancel', 3, 'Auction payment failed'],
        34 => ['failed', 4, 'Rust under the floor panel'],
        35 => ['partial', 11, null],
        36 => ['partial', 11, null],
        37 => ['fully', 11, null],
        38 => ['fully', 11, null],
        39 => ['fully', 11, null],
    ];

    /** Documents uploaded while working each stage. */
    private const DOCUMENTS = [
        S::CAR_SALE => ['proforma_invoice'],
        S::DATA_ENTRY => ['auction_sheet', 'auction_invoice'],
        S::INLAND => ['yard_pictures'],
        S::EXPORT_CERT => ['auction_document', 'export_certificate', 'english_ec'],
        S::INSP_SHIP => ['inspection_certificate'],
        S::FORWARDER => ['copy_bl', 'shipping_invoice', 'ed_document'],
        S::BL_RELEASE => ['original_bl'],
    ];

    private int $seed = 913;

    /** @var list<User> */
    private array $team = [];

    public function __construct(
        private CreateCar $createCar,
        private CompleteStage $completeStage,
        private InlandRequests $inland,
        private Documents $documents,
        private SetPaymentByHand $payment,
        private DocumentDispatches $dispatches,
        private PostComment $comments,
        private Tasks $tasks,
        private Lifecycle $lifecycle,
        private PaymentReversals $reversals,
    ) {}

    public function run(): void
    {
        if (Car::query()->where('folder_no', '26-890')->exists()) {
            $this->command?->info('Demo data is already there.');

            return;
        }

        // Stage-completed and task alerts from the walk-through would flood
        // the bell; the alarm run at the end makes the real alerts.
        $notifications = Notification::getFacadeRoot();
        Notification::fake();

        $this->seedPeopleAndLists();

        $models = CarModel::query()->get();
        $dealers = Dealer::query()->whereIn('name', array_keys(self::DEALERS))->get();
        $auctions = AuctionSite::query()->whereIn('name', self::AUCTIONS)->pluck('id');
        $loadPorts = Port::query()->where('kind', Port::KIND_LOAD)->pluck('id');

        for ($i = 0; $i < 40; $i++) {
            [$kind, $position, $reason] = self::SPECIAL[$i] ?? ['active', self::DIST[$i] ?? $this->pick(7), null];
            $countryName = $kind === 'failed' ? 'Pakistan' : self::DESTS[$this->pick(count(self::DESTS))];
            $country = Country::where('name', $countryName)->first();
            $model = $models[$this->pick($models->count())];

            // Older cars started earlier: about three days per stage, plus a
            // long tail for the closed ones.
            $start = now()->subDays(4 + $position * 3 + ($position >= 11 ? 25 + $i : $this->pick(4)));
            Carbon::setTestNow($start);

            $car = $this->createCar->handle([
                'folder_no' => '26-'.(890 + $i),
                'reference_no' => 'REF-'.(2400 + $i),
                'chassis_no' => $model->model_code.'-'.(1000000 + $this->pick(8999999)),
                'lot_no' => (string) (10000 + $this->pick(89999)),
                'make_id' => $model->make_id,
                'car_model_id' => $model->id,
                'model_code' => $model->model_code,
                'registration_year' => 2016 + $this->pick(7),
                'mileage_km' => 20000 + $this->pick(90000),
                'exterior_colour' => ['White', 'Pearl White', 'Silver', 'Black', 'Blue'][$this->pick(5)],
                'destination_country_id' => $country?->id,
                'load_port_id' => $loadPorts[$this->pick($loadPorts->count())] ?? null,
                'dealer_id' => $dealers->firstWhere('country_id', $country?->id)?->id ?? $dealers->first()?->id,
                'auction_site_id' => $auctions[$this->pick($auctions->count())] ?? null,
                'purchase_source' => 'auction_site',
                'purchase_date' => $start->toDateString(),
                'purchase_price' => (600 + $this->pick(2400)) * 1000,
                'purchase_currency' => 'JPY',
                'sale_price' => (900 + $this->pick(3000)) * 10,
                'sale_currency' => 'USD',
                'accessories' => $this->pick(100) < 18 ? ['air_bags'] : [],
            ], $this->team[2]);

            $this->walk($car, self::POSITIONS[$position] ?? null, $kind, $reason);

            Carbon::setTestNow();
        }

        // Real alerts again, so the reversals below reach the bell.
        Notification::swap($notifications);
        $this->reversedPayments();

        $this->command?->info('Demo data added: 8 people (password: password) and 40 cars.');
    }

    private function seedPeopleAndLists(): void
    {
        foreach (self::TEAM as $i => [$name, $title, $office]) {
            $user = User::query()->firstOrCreate(
                ['email' => strtolower(str_replace(' ', '.', $name)).'@demo.test'],
                ['name' => $name, 'title' => $title, 'office' => $office, 'password' => 'password'],
            );
            $user->forceFill(['email_verified_at' => now(), 'is_admin' => $i === 0])->save();
            $this->team[] = $user;
        }

        foreach (self::DEALERS as $name => $country) {
            Dealer::query()->firstOrCreate(['name' => $name], [
                'country_id' => Country::where('name', $country)->value('id'),
                'email' => 'orders@'.str_replace(' ', '-', strtolower($name)).'.test',
            ]);
        }

        foreach (self::AUCTIONS as $name) {
            AuctionSite::query()->firstOrCreate(['name' => $name]);
        }
    }

    /**
     * Complete every stage before the target, and fill part of the target.
     * A null target walks through Completed.
     */
    private function walk(Car $car, ?string $target, string $kind, ?string $reason): void
    {
        for ($guard = 0; $guard < 14; $guard++) {
            $stage = $this->rules($car)->currentStage();

            if ($stage === null) {
                break;
            }

            $owner = $this->team[self::OWNER[$stage]];

            // Stop at the target, or at the next stage when the target does
            // not apply to this car (no inspection, no accessories).
            if ($target !== null && array_search($stage, self::POSITIONS, true) >= array_search($target, self::POSITIONS, true)) {
                $this->work($car, $stage, $owner, partial: true, failed: $kind === 'failed', reason: $reason);
                $this->chatter($car, $stage, $owner, $kind === 'active');
                break;
            }

            $this->work($car, $stage, $owner, partial: false, closeClaims: $kind === 'fully');
            $this->completeStage->handle($car, $stage, $owner);
            Carbon::setTestNow(min(now()->addDays(1 + $this->pick(3))->addHours($this->pick(8)), Carbon::createFromTimestamp(time())));
        }

        // The person who works the car's current stage owns it.
        $now = $this->rules($car)->currentStage() ?? S::COMPLETED;
        $car->forceFill(['owner_id' => $this->team[self::OWNER[$now]]->id])->save();

        if ($kind === 'cancel') {
            $this->lifecycle->cancel($car->fresh(), $reason, null, $this->team[0]);
        }

        if ($target === null) {
            $this->chatter($car, S::COMPLETED, $this->team[0], false);
        }
    }

    private function rules(Car $car): StageRules
    {
        return StageRules::for(CarStateBuilder::for(Car::query()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id)));
    }

    /**
     * Fill a stage's fields and do its panel work (inland, payment,
     * dispatch, documents). Partial work stops halfway, as for the stage a
     * car is in now.
     */
    private function work(Car $car, string $stage, User $user, bool $partial, bool $failed = false, ?string $reason = null, bool $closeClaims = false): void
    {
        $car = Car::query()->with(CarStateBuilder::RELATIONS)->findOrFail($car->id);
        $fields = array_values(array_filter(StageFields::forStage($stage), fn (array $f) => ! $this->skip($f['key'], $car, $failed)));

        if ($partial) {
            $fields = array_slice($fields, 0, (int) ceil(count($fields) / 2));
        }

        foreach ($fields as $field) {
            $value = $this->value($field, $car, $failed, $reason);

            if ($value === null) {
                continue;
            }

            $owner = StageFields::owner($car, $field);
            $owner->forceFill([StageFields::column($field) => $value]);

            if ($field['type'] === 'money') {
                $owner->setAttribute(StageFields::currencyColumn($field), 'JPY');
            }

            $owner->save();

            [$scope] = explode('.', $field['key'], 2);

            if ($scope !== 'car') {
                $car->setRelation(StageFields::RELATIONS[$scope], $owner);
            }
        }

        $this->panels($car, $stage, $user, $partial);

        foreach (self::DOCUMENTS[$stage] ?? [] as $n => $type) {
            if (($partial && $n > 0) || ($type === 'inspection_certificate' && ($failed || ! $this->inspected($car)))) {
                continue;
            }
            $this->upload($car, $type, $user);
        }

        if ($stage === S::COMPLETED && $closeClaims) {
            $car->forceFill([
                'delay_claim_status' => 'completed',
                'rebate_claim_status' => 'received',
                'shaken_claim_status' => $car->has_shaken ? 'completed' : null,
            ])->save();
        }
    }

    private function panels(Car $car, string $stage, User $user, bool $partial): void
    {
        if ($stage === S::INLAND) {
            $this->inland->send($car, [
                'inland_company_id' => InlandCompany::query()->inRandomOrder()->value('id'),
                'party_mode' => InlandRequest::MODE_SAME,
                'notes' => 'Pick up after the auction gate pass.',
            ], $user);

            if (! $partial) {
                Carbon::setTestNow(now()->addHours(5));
                $this->inland->reply($car, $user);
                Carbon::setTestNow(now()->addDay());
                $this->inland->arrival($car, now(), (int) Yard::query()->inRandomOrder()->value('id'), $user);
            }
        }

        if ($stage === S::FINANCE) {
            $partial
                ? $this->payment->handle($car, 'partially_paid', 60, 'Bank transfer received, balance due.', $user)
                : $this->payment->handle($car, 'fully_paid', null, 'Ledger checked: paid in full.', $user);
        }

        if ($stage === S::DOCS_DISPATCH) {
            $documents = ['export_certificate', 'original_bl', ...($this->inspected($car) ? ['inspection_certificate'] : [])];
            $dispatch = $this->dispatches->record($car, [
                'documents' => $partial ? array_slice($documents, 0, 1) : $documents,
                'method' => DocumentDispatch::METHOD_COURIER,
                'tracking_no' => 'DHL '.(4000000000 + $this->pick(999999999)),
                'sent_to' => $car->dealer?->name,
                'dispatched_on' => now()->toDateString(),
            ], $user);

            if (! $partial) {
                $this->dispatches->receipt($dispatch, true, $user);
            }
        }
    }

    private function skip(string $key, Car $car, bool $failed): bool
    {
        $inspected = $this->inspected($car);
        $accessories = $car->carSale?->accessories_required === StageRules::YES;

        return match (true) {
            in_array($key, ['car.folder_no', 'car.chassis_no', 'car.purchase_date', 'car.auction_site_id', 'car.destination_port_id',
                'car.make_id', 'car.car_model_id', 'car.purchase_price', 'car.lot_no', 'car.load_port_id', 'car.purchase_source',
                'car.yard_id', 'car_sale.inspection_required', 'car_sale.accessories_required', 'car_sale.import_rule',
                'finance.payment_status', 'export_cert.ad_not_applicable', 'export_cert.ec_not_applicable'], true) => true,
            str_starts_with($key, 'export_cert.') && in_array(explode('.', $key)[1], ['insurance_status', 'insurer', 'refund_amount', 'application_id'], true) => true,
            str_starts_with($key, 'insp_ship.') && $key !== 'insp_ship.apply_inspection' && ! $inspected => true,
            $key === 'insp_ship.fail_reason' && ! $failed => true,
            in_array($key, ['insp_ship.ic_issue_date', 'insp_ship.ic_validity_months'], true) && $failed => true,
            in_array($key, ['accessories.dispatch_date', 'accessories.tracking_no', 'accessories.cost'], true) && ! $accessories => true,
            default => false,
        };
    }

    private function inspected(Car $car): bool
    {
        return $car->carSale?->inspection_required === StageRules::YES;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function value(array $field, Car $car, bool $failed, ?string $reason): mixed
    {
        $dealer = $car->dealer?->name ?? 'Rehan Motors';

        return match ($field['key']) {
            'car_sale.vehicle_check' => 'yes',
            'car_sale.proforma_invoice' => 'sent',
            'car_sale.auction_payment' => 'invoice_paid',
            'car.shipping_agent_id' => ShippingAgent::query()->inRandomOrder()->value('id'),
            'car.pos_no' => 'P-'.(100 + $this->pick(800)),
            'car.has_shaken' => $this->pick(3) === 0,
            'export_cert.ad_received_date' => now()->subDay()->toDateString(),
            'export_cert.issue_ec_date' => now()->toDateString(),
            'export_cert.ec_expiry_date' => now()->addMonths(6)->toDateString(),
            'export_cert.share_ec' => 'shared',
            'export_cert.english_ec' => 'done',
            'export_cert.in_land_transport' => 'done',
            'insp_ship.apply_inspection' => $this->inspected($car),
            'insp_ship.inspection_company_id' => InspectionCompany::query()->where('country_id', $car->destination_country_id)->value('id')
                ?? InspectionCompany::query()->value('id'),
            'insp_ship.inspection_date' => now()->subDay()->toDateString(),
            'insp_ship.inspection_result' => $failed ? 'failed' : 'pass',
            'insp_ship.fail_reason' => $reason,
            'insp_ship.ic_issue_date' => now()->toDateString(),
            'insp_ship.ic_validity_months' => 3,
            'insp_ship.booking_status' => 'confirmed',
            'forwarder.request_consignee_detail' => 'provided',
            'forwarder.consignee_name' => self::CONSIGNEES[$car->id % count(self::CONSIGNEES)],
            'forwarder.consignee_phone' => '+1 555 01'.str_pad((string) ($car->id % 100), 2, '0', STR_PAD_LEFT),
            'forwarder.consignee_id' => 'ID-'.(200000 + $car->id * 37),
            'forwarder.consignee_address' => ($car->id % 90 + 10).' Harbour Road, '.($car->destinationPort?->name ?? 'Karachi'),
            'forwarder.company_name' => $dealer,
            'forwarder.company_email' => 'shipping@'.str_replace(' ', '-', strtolower($dealer)).'.test',
            'forwarder.incorporate_cost' => 'done',
            'forwarder.bl_copy_status' => 'received',
            'forwarder.bl_copy_issue_date' => now()->toDateString(),
            'forwarder.review_consignee_details' => 'approved',
            'forwarder.shipping_invoice_status' => 'received',
            'forwarder.vessel_name' => self::VESSELS[$car->id % count(self::VESSELS)],
            'forwarder.etd' => now()->addDays(2)->toDateString(),
            'forwarder.eta' => now()->addDays(28)->toDateString(),
            'bl_release.bl_dispatch_method' => 'courier',
            'bl_release.bl_courier_tracking_id' => 'DHL '.(5000000000 + $car->id * 7919),
            'bl_release.bl_delivery_status' => 'delivered',
            'bl_release.dispatch_date' => now()->toDateString(),
            'accessories.acc_required' => $car->carSale?->accessories_required === StageRules::YES,
            'accessories.dispatch_date' => now()->toDateString(),
            'accessories.tracking_no' => 'JP-POST '.(70000000 + $car->id),
            'accessories.cost' => 15000,
            'completed.recycle_fee' => 9890,
            'completed.recycle_app_date' => now()->toDateString(),
            'completed.recycle_app_status' => 'submitted',
            'completed.recycle_payment_received' => 'received',
            default => match ($field['type']) {
                'check' => true,
                'date' => now()->toDateString(),
                default => null,
            },
        };
    }

    private function upload(Car $car, string $type, User $user): void
    {
        $name = "{$car->folder_no}-{$type}";
        $file = $type === 'yard_pictures'
            ? UploadedFile::fake()->image("{$name}.jpg", 640, 480)
            : UploadedFile::fake()->createWithContent("{$name}.pdf", "%PDF-1.4\n% OTOZ Flow demo: {$name}\n%%EOF\n");

        $this->documents->upload($car->fresh(), $type, [$file], true, $user);
    }

    /**
     * A comment or two and, for cars still moving, an open task.
     */
    private function chatter(Car $car, string $stage, User $owner, bool $task): void
    {
        $lead = $this->team[0];
        $first = explode(' ', $owner->name)[0];

        $this->comments->handle($car, "@{$first} where are we on this one? The dealer asked this morning.", null, $lead);
        $this->comments->handle($car, 'Working on it, will update by end of day.', null, $owner);

        if ($task) {
            $this->tasks->create([
                'car_id' => $car->id,
                'title' => 'Follow up '.str_replace('_', ' ', $stage).' for '.$car->folder_no,
                'type' => $this->pick(2) === 0 ? 'call' : 'follow_up',
                'description' => 'Check the open items in the drawer and update the dealer.',
                'completion_rule' => 'any',
                'due_on' => now()->addDays($this->pick(5) - 2)->toDateString(),
                'assignees' => [$owner->id],
            ], $lead);
        }
    }

    /**
     * Two reversed payments (DECISIONS.md D1): one still open on the car at
     * BL Release (the design's "Receipt reversed after Fully Paid"), one
     * resolved on the car at Docs Dispatch.
     */
    private function reversedPayments(): void
    {
        $finance = $this->team[6];
        $open = Car::query()->where('folder_no', '26-915')->firstOrFail();
        $resolved = Car::query()->where('folder_no', '26-916')->firstOrFail();

        Carbon::setTestNow(now()->subDays(2));
        $this->reversals->reverse($resolved, 0, 'KurumaBook reversed receipt R-20418: transfer bounced.', $finance);
        Carbon::setTestNow(now()->addDay());
        $this->reversals->resolve($resolved, 'Paid again by bank transfer, ledger ref R-20433.', $finance);
        Carbon::setTestNow();

        $this->reversals->reverse($open, 60, 'KurumaBook reversed receipt R-20502: dealer disputed the final invoice.', $finance);
    }

    /** The design's seeded random numbers, so every run gives the same cars. */
    private function pick(int $n): int
    {
        $this->seed = ($this->seed * 1664525 + 1013904223) % 4294967296;

        return (int) floor($this->seed / 4294967296 * max($n, 1));
    }
}
