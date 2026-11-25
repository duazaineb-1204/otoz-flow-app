<?php

use App\Actions\Cars\CreateCar;
use App\Models\Car;
use App\Models\Make;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use App\Support\CertificateExpiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-951', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-5551234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);

    // At Export Cert: Car Sale, Data Entry and Inland done earlier.
    foreach (['car_sale', 'data_entry', 'inland'] as $stage) {
        $this->car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
    }
});

afterEach(fn () => Carbon::setTestNow());

function setExportCert(string $field, mixed $value)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->patch(route('cars.stages.update', ['car' => test()->car, 'stage' => 'export_cert']), [
            'field' => "export_cert.{$field}",
            'value' => $value,
        ]);
}

describe('the Japan / Pakistan gate', function () {
    it('refuses the Pakistan side until the Japan side is done', function () {
        setExportCert('share_ec', 'shared')
            ->assertSessionHasErrors(['value' => __('stage_locks.japan_side_first')]);

        expect($this->car->exportCert()->value('share_ec'))->toBeNull();
    });

    it('lets the Japan side be filled first', function () {
        setExportCert('ad_received_date', '2026-11-05')->assertSessionHasNoErrors();

        expect($this->car->exportCert->fresh()->ad_received_date->toDateString())->toBe('2026-11-05');
    });
});

describe('date order', function () {
    it('refuses AD received and EC issue dates in the future (Japan time)', function () {
        setExportCert('ad_received_date', '2026-11-21')->assertSessionHasErrors(['value' => __('stage_dates.not_future')]);
        setExportCert('issue_ec_date', '2026-11-21')->assertSessionHasErrors('value');

        // Already the 21st in Japan at 15:30 UTC on the 20th.
        Carbon::setTestNow(Carbon::parse('2026-11-20 15:30', 'UTC'));
        setExportCert('issue_ec_date', '2026-11-21')->assertSessionHasNoErrors();
    });

    it('needs the expiry after the issue date', function () {
        setExportCert('issue_ec_date', '2026-11-10');

        setExportCert('ec_expiry_date', '2026-11-10')
            ->assertSessionHasErrors(['value' => __('stage_dates.after', ['other' => __('stage_dates.labels.export_cert.issue_ec_date')])]);
        setExportCert('ec_expiry_date', '2026-11-01')->assertSessionHasErrors('value');
        setExportCert('ec_expiry_date', '2027-02-10')->assertSessionHasNoErrors();

        expect($this->car->exportCert->fresh()->ec_expiry_date->toDateString())->toBe('2027-02-10');
    });

    it('keeps the issue date before a saved expiry', function () {
        setExportCert('ec_expiry_date', '2026-11-15')->assertSessionHasNoErrors();

        setExportCert('issue_ec_date', '2026-11-16')
            ->assertSessionHasErrors(['value' => __('stage_dates.before', ['other' => __('stage_dates.labels.export_cert.ec_expiry_date')])]);
        setExportCert('issue_ec_date', '2026-11-14')->assertSessionHasNoErrors();
    });

    it('allows clearing a date', function () {
        setExportCert('issue_ec_date', '2026-11-10');
        setExportCert('ec_expiry_date', '2027-02-10');

        setExportCert('issue_ec_date', null)->assertSessionHasNoErrors();
        expect($this->car->exportCert->fresh()->issue_ec_date)->toBeNull();
    });

    it('says it in Japanese too', function () {
        app()->setLocale('ja');

        expect(__('stage_dates.after', ['other' => __('stage_dates.labels.export_cert.issue_ec_date')]))
            ->toBe('EC発行日より後の日付にしてください。');
    });
});

describe('certificate expiry', function () {
    it('counts Japan calendar days, 0 on the day, negative once past', function () {
        expect(CertificateExpiry::daysLeft('2026-11-27'))->toBe(7)
            ->and(CertificateExpiry::daysLeft('2026-11-20'))->toBe(0)
            ->and(CertificateExpiry::daysLeft('2026-11-18'))->toBe(-2)
            ->and(CertificateExpiry::daysLeft(null))->toBeNull()
            // 16:00 UTC on the 20th is already the 21st in Japan.
            ->and(CertificateExpiry::daysLeft('2026-11-27', Carbon::parse('2026-11-20 16:00', 'UTC')))->toBe(6);
    });

    it('warns within the first reminder and flags expired', function () {
        expect(CertificateExpiry::status(30))->toBe('normal')
            ->and(CertificateExpiry::status(8))->toBe('normal')
            ->and(CertificateExpiry::status(7))->toBe('warning')
            ->and(CertificateExpiry::status(0))->toBe('warning')
            ->and(CertificateExpiry::status(-1))->toBe('expired');
    });

    it('reads the reminder days from config, largest first', function () {
        expect(CertificateExpiry::reminderDays())->toBe([7, 5, 3, 2, 1]);

        config(['flow.certificate_expiry.reminder_days' => [3, 10, 0, 3]]);

        expect(CertificateExpiry::reminderDays())->toBe([10, 3])
            ->and(CertificateExpiry::status(10))->toBe('warning');
    });

    it('gives the drawer the EC expiry once the date is set', function () {
        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.ecExpiry', null));

        $this->car->exportCert()->updateOrCreate([], ['issue_ec_date' => '2026-11-10', 'ec_expiry_date' => '2026-11-25']);

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.ecExpiry', [
                'date' => '2026-11-25', 'daysLeft' => 5, 'status' => 'warning', 'reminders' => [7, 5, 3, 2, 1],
            ]));
    });
});

describe('after Export Cert', function () {
    it('goes to Insp & Ship when inspection applies, else straight to Forwarder', function () {
        $fill = function (Car $car) {
            $car->update(['has_shaken' => false]);
            $car->exportCert()->updateOrCreate([], [
                'ad_received_date' => '2026-11-05', 'issue_ec_date' => '2026-11-08', 'ec_expiry_date' => '2027-02-08',
                'share_ec' => 'shared', 'english_ec' => 'done', 'in_land_transport' => 'done',
            ]);
        };
        $fill($this->car);

        $rules = fn (Car $car) => StageRules::for(CarStateBuilder::for($car->fresh()));

        $this->car->carSale->update(['inspection_required' => 'no']);
        expect($rules($this->car)->nextAfter('export_cert'))->toBe('forwarder');

        $this->car->carSale->update(['inspection_required' => 'yes']);
        expect($rules($this->car)->nextAfter('export_cert'))->toBe('insp_ship');
    });
});
