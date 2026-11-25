<?php

use App\Services\Flow\CarState;
use App\Services\Flow\StageRules as R;

/*
 * The stage rule engine (PLAN.md 4.2–4.3), on hand-built car snapshots.
 * `fullCar()` has every stage filled in; tests take parts away.
 */

/**
 * A car with every stage's fields filled, inspection required, no
 * accessories, BL sent by courier. `$completed` lists finished stages.
 */
function fullCar(array $completed = [], array $overrides = []): CarState
{
    $data = [
        'car' => [
            'folder_no' => '26-901', 'purchase_date' => '2026-11-01', 'auction_site_id' => 1,
            'destination_port_id' => 1, 'make_id' => 1, 'chassis_no' => 'NHP10-1234567',
            'purchase_price' => 850000, 'shipping_agent_id' => 1, 'purchase_source' => 'auction_site',
            'has_shaken' => false, 'yard_id' => 1,
        ],
        'stages' => [
            'car_sale' => [
                'vehicle_check' => 'yes', 'import_rule' => 'verified', 'inspection_required' => 'yes',
                'accessories_required' => 'no', 'customer_approval' => true, 'auction_payment' => 'invoice_paid',
                'car_purchased' => true,
            ],
            'export_cert' => [
                'ad_received_date' => '2026-11-05', 'issue_ec_date' => '2026-11-08',
                'ec_expiry_date' => '2027-02-08', 'share_ec' => 'shared', 'english_ec' => 'done',
                'in_land_transport' => 'done',
            ],
            'insp_ship' => [
                'apply_inspection' => true, 'inspection_company_id' => 4, 'inspection_date' => '2026-11-12',
                'inspection_result' => 'pass', 'ic_issue_date' => '2026-11-13', 'booking_status' => 'confirmed',
            ],
            'forwarder' => [
                'request_consignee_detail' => 'provided', 'consignee_name' => 'Rehan Motors',
                'consignee_phone' => '+92 300 0000000', 'consignee_address' => 'Karachi',
                'company_email' => 'ops@rehan.example', 'incorporate_cost' => 'done', 'bl_copy_status' => 'received',
                'review_consignee_details' => 'approved', 'shipping_invoice_status' => 'received',
                'vessel_name' => 'MV Kobe Star', 'etd' => '2026-11-20', 'eta' => '2026-12-10',
                'car_boarded' => true, 'export_document' => true,
            ],
            'finance' => ['share_final_invoice' => true, 'payment_status' => 'fully_paid', 'send_docs_approval' => true],
            'bl_release' => [
                'bl_dispatch_method' => 'courier', 'bl_delivery_status' => 'dispatched',
                'bl_courier_tracking_id' => 'DHL-123',
            ],
            'completed' => [
                'recycle_fee' => 5000, 'recycle_app_date' => '2027-01-10', 'recycle_payment_received' => 'received',
            ],
        ],
        'inland' => [
            'company_id' => 1, 'party_mode' => 'same_company',
            'requested_at' => '2026-11-02 10:00', 'receiver_at' => '2026-11-04 15:00',
        ],
        'documents' => ['auction_document', 'export_certificate'],
        'dispatches' => [[
            'documents' => ['export_certificate', 'original_bl', 'inspection_certificate'],
            'method' => 'courier', 'tracking_no' => 'EMS-1',
        ]],
        'completed' => $completed,
    ];

    // Lists (dispatches, documents) are replaced whole; the rest is merged.
    $lists = array_intersect_key($overrides, array_flip(['dispatches', 'documents']));

    return CarState::make([...array_replace_recursive($data, array_diff_key($overrides, $lists)), ...$lists]);
}

/** Stages done before `$stage` on the full car's path. */
function doneBefore(string $stage): array
{
    $path = R::for(fullCar())->path();

    return array_slice($path, 0, array_search($stage, $path, true));
}

describe('where a car is', function () {
    it('starts a new car in Car Sale, with everything after it locked', function () {
        $rules = R::for(CarState::make());

        expect($rules->currentStage())->toBe('car_sale')
            ->and($rules->currentNumber())->toBe(0)
            ->and($rules->status('car_sale'))->toBe(R::STATUS_CURRENT)
            ->and($rules->status('data_entry'))->toBe(R::STATUS_LOCKED);
    });

    it('keeps current_stage at 1 while Inland runs, then moves to Export Cert', function () {
        $inInland = R::for(fullCar(['car_sale', 'data_entry']));
        $afterInland = R::for(fullCar(['car_sale', 'data_entry', 'inland']));

        expect($inInland->currentStage())->toBe('inland')
            ->and($inInland->currentNumber())->toBe(1)
            ->and($afterInland->currentStage())->toBe('export_cert')
            ->and($afterInland->currentNumber())->toBe(2);
    });

    it('stays at Completed (9) once every stage is done', function () {
        $rules = R::for(fullCar(R::for(fullCar())->path()));

        expect($rules->currentStage())->toBeNull()
            ->and($rules->currentNumber())->toBe(9);
    });

    it('marks done, current, locked and skipped stages', function () {
        $rules = R::for(fullCar(['car_sale', 'data_entry', 'inland']));

        expect($rules->status('car_sale'))->toBe(R::STATUS_DONE)
            ->and($rules->status('export_cert'))->toBe(R::STATUS_CURRENT)
            ->and($rules->status('finance'))->toBe(R::STATUS_LOCKED)
            ->and($rules->status('accessories'))->toBe(R::STATUS_SKIPPED);
    });
});

describe('which stages apply', function () {
    it('includes Insp & Ship only when inspection is required', function (?string $value, bool $applies) {
        $car = fullCar(overrides: ['stages' => ['car_sale' => ['inspection_required' => $value]]]);

        expect(R::for($car)->applies('insp_ship'))->toBe($applies);
    })->with([['yes', true], ['no', false], [null, false]]);

    it('includes Accessories only when accessories are required', function (?string $value, bool $applies) {
        $car = fullCar(overrides: ['stages' => ['car_sale' => ['accessories_required' => $value]]]);

        expect(R::for($car)->applies('accessories'))->toBe($applies);
    })->with([['yes', true], ['no', false], [null, false]]);

    it('skips Docs Dispatch only when the BL is surrendered', function (?string $method, bool $applies) {
        $car = fullCar(overrides: ['stages' => ['bl_release' => ['bl_dispatch_method' => $method]]]);

        expect(R::for($car)->applies('docs_dispatch'))->toBe($applies);
    })->with([['courier', true], ['email_whatsapp', true], [null, true], ['surrender', false]]);

    it('always includes the other stages, Inland among them', function () {
        expect(R::for(CarState::make())->path())->toBe([
            'car_sale', 'data_entry', 'inland', 'export_cert', 'forwarder', 'finance',
            'bl_release', 'docs_dispatch', 'completed',
        ]);
    });
});

describe('where a car goes next', function () {
    it('follows the path', function (string $from, ?string $to) {
        expect(R::for(fullCar())->nextAfter($from))->toBe($to);
    })->with([
        ['car_sale', 'data_entry'],
        ['data_entry', 'inland'],
        ['inland', 'export_cert'],
        ['export_cert', 'insp_ship'],
        ['insp_ship', 'forwarder'],
        ['bl_release', 'docs_dispatch'],
        ['docs_dispatch', 'completed'],
        ['completed', null],
    ]);

    it('goes from Export Cert straight to Forwarder without inspection', function () {
        $rules = R::for(fullCar(overrides: ['stages' => ['car_sale' => ['inspection_required' => 'no']]]));

        expect($rules->nextAfter('export_cert'))->toBe('forwarder')
            ->and($rules->skippedAfter('export_cert'))->toBe(['insp_ship']);
    });

    it('skips Docs Dispatch after a surrendered BL', function (string $accessories, string $next, array $skipped) {
        $rules = R::for(fullCar(overrides: ['stages' => [
            'bl_release' => ['bl_dispatch_method' => 'surrender'],
            'car_sale' => ['accessories_required' => $accessories],
        ]]));

        expect($rules->nextAfter('bl_release'))->toBe($next)
            ->and($rules->skippedAfter('bl_release'))->toBe($skipped);
    })->with([
        'with accessories' => ['yes', 'accessories', ['docs_dispatch']],
        'without accessories' => ['no', 'completed', ['docs_dispatch', 'accessories']],
    ]);
});

describe('what each stage needs', function () {
    it('lets a fully filled stage be completed when it is current', function (string $stage) {
        $rules = R::for(fullCar(doneBefore($stage)));

        expect($rules->missing($stage))->toBe([])
            ->and($rules->blockers($stage))->toBe([])
            ->and($rules->canComplete($stage))->toBeTrue();
    })->with(['car_sale', 'data_entry', 'inland', 'export_cert', 'insp_ship', 'forwarder', 'finance', 'bl_release', 'docs_dispatch', 'completed']);

    it('does not complete a stage that is not current', function () {
        $rules = R::for(fullCar(['car_sale']));

        expect($rules->canComplete('forwarder'))->toBeFalse()
            ->and($rules->canComplete('car_sale'))->toBeFalse();
    });

    it('lists Car Sale requirements in order, with approvals needing a yes', function () {
        expect(R::for(CarState::make(['stages' => ['car_sale' => ['customer_approval' => false]]]))->missing('car_sale'))
            ->toBe([
                'car_sale.vehicle_check', 'car_sale.import_rule', 'car_sale.inspection_required',
                'car_sale.accessories_required', 'car_sale.customer_approval', 'car_sale.auction_payment',
                'car_sale.car_purchased',
            ]);
    });

    it('needs the destination port at Data Entry, but not the model', function () {
        $rules = R::for(fullCar(['car_sale'], ['car' => ['destination_port_id' => null, 'car_model_id' => null]]));

        expect($rules->missing('data_entry'))->toBe(['car.destination_port_id']);
    });

    it('counts a purchase price of 0 as entered', function () {
        expect(R::for(fullCar(['car_sale'], ['car' => ['purchase_price' => 0]]))->missing('data_entry'))->toBe([]);
    });

    it('needs sender and receiver names when inland parties are separate', function () {
        $rules = R::for(fullCar(['car_sale', 'data_entry'], ['inland' => ['party_mode' => 'separate_parties']]));

        expect($rules->missing('inland'))->toBe(['inland.sender_name', 'inland.receiver_name']);
    });

    it('needs the yard and the arrival time before Inland is done', function () {
        $rules = R::for(fullCar(['car_sale', 'data_entry'], [
            'inland' => ['receiver_at' => null],
            'car' => ['yard_id' => null],
        ]));

        expect($rules->missing('inland'))->toBe(['inland.receiver_at', 'car.yard_id']);
    });

    it('opens the Pakistan side of Export Cert only after the Japan side, AD and EC files included', function () {
        $car = CarState::make([
            'car' => ['has_shaken' => true],
            'stages' => ['export_cert' => ['ad_received_date' => '2026-11-05', 'issue_ec_date' => '2026-11-08', 'ec_expiry_date' => '2027-02-08']],
            'documents' => ['auction_document'],
        ]);

        expect(R::for($car)->japanSideComplete())->toBeFalse()
            ->and(R::for($car)->missing('export_cert'))->toBe([
                'doc.export_certificate', 'export_cert.share_ec', 'export_cert.english_ec', 'export_cert.in_land_transport',
            ]);

        $withEc = CarState::make([...(array) $car, 'documents' => ['auction_document', 'export_certificate']]);
        expect(R::for($withEc)->japanSideComplete())->toBeTrue();
    });

    it('counts "has shaken: no" as answered', function () {
        expect(R::for(fullCar(doneBefore('export_cert'), ['car' => ['has_shaken' => false]]))->missing('export_cert'))->toBe([]);
    });

    it('needs only the "apply for inspection" answer when the answer is no', function () {
        $rules = R::for(fullCar(doneBefore('insp_ship'), ['stages' => ['insp_ship' => [
            'apply_inspection' => false, 'inspection_company_id' => null, 'inspection_result' => null,
        ]]]));

        expect($rules->missing('insp_ship'))->toBe([])
            ->and($rules->missingDocuments('insp_ship'))->toBe([])
            ->and(R::for(CarState::make(['stages' => ['car_sale' => ['inspection_required' => 'yes']]]))->missing('insp_ship'))
            ->toBe(['insp_ship.apply_inspection']);
    });

    it('needs Finance fully paid, with the invoice shared and docs approved', function () {
        $rules = R::for(fullCar(doneBefore('finance'), ['stages' => ['finance' => [
            'payment_status' => 'partially_paid', 'send_docs_approval' => false,
        ]]]));

        expect($rules->missing('finance'))->toBe(['finance.payment_status', 'finance.send_docs_approval']);
    });

    it('needs a tracking ID for a courier BL, not for email', function (string $method, array $missing) {
        $rules = R::for(fullCar(doneBefore('bl_release'), ['stages' => ['bl_release' => [
            'bl_dispatch_method' => $method, 'bl_courier_tracking_id' => null,
        ]]]));

        expect($rules->missing('bl_release'))->toBe($missing);
    })->with([
        ['courier', ['bl_release.bl_courier_tracking_id']],
        ['email_whatsapp', []],
    ]);

    it('takes Docs Dispatch from the dispatch records', function () {
        $none = R::for(fullCar(doneBefore('docs_dispatch'), ['dispatches' => []]));

        expect($none->missing('docs_dispatch'))->toBe([
            'dispatch.export_certificate', 'dispatch.original_bl', 'dispatch.inspection_certificate', 'dispatch.tracking_no',
        ]);
    });

    it('needs a tracking number on every courier dispatch', function () {
        $state = fullCar(doneBefore('docs_dispatch'));
        $state = CarState::make([...(array) $state, 'dispatches' => [
            ['documents' => ['export_certificate', 'original_bl', 'inspection_certificate'], 'method' => 'email_whatsapp'],
            ['documents' => ['original_bl'], 'method' => 'courier', 'tracking_no' => ''],
        ]]);

        expect(R::for($state)->missing('docs_dispatch'))->toBe(['dispatch.tracking_no']);
    });

    it('does not ask for the IC to be dispatched when the car was not inspected', function () {
        $state = fullCar(overrides: ['stages' => ['car_sale' => ['inspection_required' => 'no']]]);
        $state = CarState::make([...(array) $state, 'completed' => doneBefore('docs_dispatch'), 'dispatches' => [
            ['documents' => ['export_certificate', 'original_bl'], 'method' => 'courier', 'tracking_no' => 'EMS-2'],
        ]]);

        expect(R::for($state)->missing('docs_dispatch'))->toBe([]);
    });

    it('asks whether accessories go, then their details', function (?bool $required, array $missing) {
        $car = CarState::make([
            'stages' => [
                'car_sale' => ['accessories_required' => 'yes'],
                'accessories' => ['acc_required' => $required],
            ],
        ]);

        expect(R::for($car)->missing('accessories'))->toBe($missing);
    })->with([
        'not answered' => [null, ['accessories.acc_required']],
        'none to send' => [false, []],
        'to send' => [true, ['accessories.dispatch_date', 'accessories.tracking_no', 'accessories.cost']],
    ]);

    it('needs the recycle claim to complete the car', function () {
        expect(R::for(CarState::make())->missing('completed'))
            ->toBe(['completed.recycle_fee', 'completed.recycle_app_date', 'completed.recycle_payment_received']);
    });

    it('needs nothing from a stage that does not apply', function () {
        $rules = R::for(CarState::make());

        expect($rules->requirements('accessories'))->toBe([])
            ->and($rules->missingDocuments('accessories'))->toBe([]);
    });
});

describe('documents', function () {
    it('lists expected documents without letting them block completion', function () {
        $rules = R::for(fullCar(['car_sale']));

        expect($rules->missingDocuments('data_entry'))->toBe(['doc.auction_sheet', 'doc.auction_invoice'])
            ->and($rules->canComplete('data_entry'))->toBeTrue();
    });

    it('accepts a commercial invoice for the shipping invoice, and a surrendered BL for the original', function () {
        $state = CarState::make([...(array) fullCar(), 'documents' => [
            'copy_bl', 'commercial_invoice', 'ed_document', 'bl_surrendered',
        ]]);

        expect(R::for($state)->missingDocuments('forwarder'))->toBe([])
            ->and(R::for($state)->missingDocuments('bl_release'))->toBe([]);
    });
});

describe('inspection failure', function () {
    $failed = fn (array $insp) => fullCar(doneBefore('insp_ship'), ['stages' => ['insp_ship' => [
        'inspection_result' => 'failed', ...$insp,
    ]]]);

    it('needs a reason and a decision', function () use ($failed) {
        expect(R::for($failed([]))->missing('insp_ship'))
            ->toBe(['insp_ship.fail_reason', 'insp_ship.repair_decision']);
    });

    it('blocks the stage once re-auction is chosen', function () use ($failed) {
        $rules = R::for($failed(['fail_reason' => 'Rust', 'repair_decision' => 're_auction']));

        expect($rules->missing('insp_ship'))->toBe([])
            ->and($rules->blockers('insp_ship'))->toBe([R::BLOCK_REAUCTION_CHOSEN])
            ->and($rules->canComplete('insp_ship'))->toBeFalse();
    });

    it('asks the customer about re-inspection after a repair', function () use ($failed) {
        expect(R::for($failed(['fail_reason' => 'Rust', 'repair_decision' => 'repair']))->missing('insp_ship'))
            ->toBe(['insp_ship.re_inspection_customer_approval']);
    });

    it('needs the repair invoice, and no IC, when the customer declines re-inspection', function () use ($failed) {
        $rules = R::for($failed([
            'fail_reason' => 'Rust', 'repair_decision' => 'repair', 're_inspection_customer_approval' => 'no',
            'ic_issue_date' => null,
        ]));

        expect($rules->missing('insp_ship'))->toBe(['doc.repair_invoice'])
            ->and($rules->missingDocuments('insp_ship'))->toBe([]);
    });

    it('needs the re-inspection details when the customer agrees', function () use ($failed) {
        expect(R::for($failed([
            'fail_reason' => 'Rust', 'repair_decision' => 'repair', 're_inspection_customer_approval' => 'yes',
        ]))->missing('insp_ship'))->toBe([
            'insp_ship.re_inspection_requested', 'insp_ship.re_inspection_cost',
            'insp_ship.re_inspection_date', 'insp_ship.re_inspection_result',
        ]);
    });

    it('completes after a passed re-inspection with its IC', function () use ($failed) {
        $rules = R::for($failed([
            'fail_reason' => 'Rust', 'repair_decision' => 'repair', 're_inspection_customer_approval' => 'yes',
            're_inspection_requested' => true, 're_inspection_cost' => 30000, 're_inspection_date' => '2026-11-20',
            're_inspection_result' => 'pass',
        ]));

        expect($rules->canComplete('insp_ship'))->toBeTrue();
    });

    it('blocks after a failed re-inspection until a new decision', function () use ($failed) {
        $rules = R::for($failed([
            'fail_reason' => 'Rust', 'repair_decision' => 'repair', 're_inspection_customer_approval' => 'yes',
            're_inspection_requested' => true, 're_inspection_cost' => 30000, 're_inspection_date' => '2026-11-20',
            're_inspection_result' => 'failed',
        ]));

        expect($rules->blockers('insp_ship'))->toBe([R::BLOCK_REINSPECTION_FAILED]);
    });
});

describe('blockers', function () {
    it('holds BL Release until Finance is fully paid', function () {
        $rules = R::for(fullCar(doneBefore('bl_release'), ['stages' => ['finance' => ['payment_status' => 'partially_paid']]]));

        expect($rules->blockers('bl_release'))->toBe([R::BLOCK_NOT_FULLY_PAID])
            ->and($rules->canComplete('bl_release'))->toBeFalse();
    });

    it('holds every stage but Insp & Ship while a re-auction runs', function () {
        $state = CarState::make([...(array) fullCar(doneBefore('insp_ship')), 'reauction' => CarState::REAUCTION_IN_PROGRESS]);
        $rules = R::for($state);

        expect($rules->blockers('forwarder'))->toBe([R::BLOCK_REAUCTION_IN_PROGRESS])
            ->and($rules->status('forwarder'))->toBe(R::STATUS_LOCKED)
            ->and($rules->blockers('insp_ship'))->toBe([]);
    });

    it('leaves only Completed after a re-auction sale', function () {
        $state = CarState::make([...(array) fullCar(doneBefore('insp_ship')), 'reauction' => CarState::REAUCTION_SOLD]);
        $rules = R::for($state);

        expect($rules->path())->toBe(['car_sale', 'data_entry', 'inland', 'export_cert', 'completed'])
            ->and($rules->currentStage())->toBe('completed')
            ->and($rules->status('forwarder'))->toBe(R::STATUS_SKIPPED);
    });
});

describe('progress and the report', function () {
    it('counts requirements met', function () {
        expect(R::for(CarState::make())->progress('car_sale'))->toBe(0)
            ->and(R::for(fullCar())->progress('car_sale'))->toBe(100)
            ->and(R::for(CarState::make(['stages' => ['car_sale' => [
                'vehicle_check' => 'yes', 'import_rule' => 'verified', 'inspection_required' => 'no',
            ]]]))->progress('car_sale'))->toBe(42)
            ->and(R::for(CarState::make())->progress('accessories'))->toBe(100);
    });

    it('reports every stage for the drawer', function () {
        $report = R::for(fullCar(['car_sale']))->report();

        expect($report)->toHaveCount(11)
            ->and($report[1])->toBe([
                'key' => 'data_entry',
                'status' => R::STATUS_CURRENT,
                'missing' => [],
                'documents' => ['doc.auction_sheet', 'doc.auction_invoice'],
                'blockers' => [],
                'met' => 8,
                'total' => 8,
                'progress' => 100,
                'canComplete' => true,
            ])
            ->and($report[9]['status'])->toBe(R::STATUS_SKIPPED);
    });
});
