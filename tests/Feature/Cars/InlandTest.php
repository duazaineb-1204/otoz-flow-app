<?php

use App\Actions\Cars\CreateCar;
use App\Actions\Inland\InlandRequests;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\InlandCompany;
use App\Models\InlandRequest;
use App\Models\Make;
use App\Models\User;
use App\Models\Yard;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', 'Asia/Tokyo'));
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-941', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-7654321',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
    $this->company = InlandCompany::factory()->create(['name' => 'Global Autos', 'channel' => 'email', 'is_active' => true]);
    $this->other = InlandCompany::factory()->create(['name' => 'HBI Co.', 'channel' => 'phone', 'is_active' => true]);
    $this->yard = Yard::factory()->create(['name' => 'Yokohama Yard', 'is_active' => true]);
});

afterEach(fn () => Carbon::setTestNow());

/** Put the car in Inland: Car Sale and Data Entry done earlier. */
function atInland(Car $car): Car
{
    foreach (['car_sale', 'data_entry'] as $stage) {
        $car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
    }
    $car->update(['purchase_source' => 'auction_site']);

    return $car;
}

function inlandPost(string $action, array $data = [])
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route("cars.inland.{$action}", test()->car), $data);
}

function sendTo(InlandCompany $company, array $extra = [])
{
    return inlandPost('send', ['inland_company_id' => $company->id, 'party_mode' => 'same_company', ...$extra]);
}

describe('sending the request', function () {
    it('records it with a reply due in 24 hours and starts inland transport', function () {
        atInland($this->car);

        sendTo($this->company)
            ->assertRedirect(route('board', ['car' => $this->car->id]))
            ->assertSessionHas('toast', ['key' => 'inland.toast.sent', 'params' => ['folder' => '26-941']]);

        $request = $this->car->inlandRequest()->sole();
        expect($request->only('inland_company_id', 'party_mode', 'channel', 'status', 'approval_status', 'requested_by'))
            ->toBe([
                'inland_company_id' => $this->company->id, 'party_mode' => 'same_company', 'channel' => 'email',
                'status' => 'pending', 'approval_status' => 'pending', 'requested_by' => $this->user->id,
            ])
            ->and($request->reply_due_at->equalTo(now()->addHours(24)))->toBeTrue()
            ->and($this->car->exportCert->fresh()->in_land_transport)->toBe('in_progress');

        $log = ActivityLog::where('type', ActivityLog::TYPE_INLAND)->sole();
        expect($log->only('field', 'stage', 'new_value', 'user_id'))
            ->toBe(['field' => 'inland.request', 'stage' => 'inland', 'new_value' => 'Global Autos', 'user_id' => $this->user->id]);
    });

    it('gives a local company the extra allowance', function () {
        atInland($this->car)->update(['purchase_source' => 'local_dealer']);
        config(['flow.lenient_deadline_extra' => ['duration' => 12, 'unit' => 'hours']]);

        sendTo($this->company);

        expect($this->car->inlandRequest()->sole()->reply_due_at->equalTo(now()->addHours(36)))->toBeTrue();
    });

    it('needs a sender and a receiver for separate parties', function () {
        atInland($this->car);

        sendTo($this->company, ['party_mode' => 'separate_parties'])
            ->assertSessionHasErrors(['sender_name', 'receiver_name']);

        sendTo($this->company, ['party_mode' => 'separate_parties', 'sender_name' => 'Kenji Mori', 'receiver_name' => 'Yard desk'])
            ->assertSessionHasNoErrors();

        expect($this->car->inlandRequest()->sole()->only('sender_name', 'receiver_name'))
            ->toBe(['sender_name' => 'Kenji Mori', 'receiver_name' => 'Yard desk']);
    });

    it('drops sender and receiver for one inland company', function () {
        atInland($this->car);

        sendTo($this->company, ['sender_name' => 'Kenji Mori', 'receiver_name' => 'Yard desk']);

        expect($this->car->inlandRequest()->sole()->only('sender_name', 'receiver_name'))
            ->toBe(['sender_name' => null, 'receiver_name' => null]);
    });

    it('refuses a switched-off company', function () {
        atInland($this->car);
        $this->company->update(['is_active' => false]);

        sendTo($this->company)->assertSessionHasErrors('inland_company_id');
    });

    it('works only while Inland is the current step', function () {
        sendTo($this->company)->assertSessionHasErrors('inland');

        expect(InlandRequest::count())->toBe(0);
    });

    it('refuses cars that are no longer active', function () {
        atInland($this->car)->forceFill(['lifecycle_status' => 'cancelled'])->save();

        sendTo($this->company)->assertForbidden();
        inlandPost('reply')->assertForbidden();
        inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id])->assertForbidden();
        expect(InlandRequest::count())->toBe(0);
    });
});

describe('choosing another company', function () {
    it('cancels the open request and restarts the 24-hour clock', function () {
        atInland($this->car);
        sendTo($this->company);
        Carbon::setTestNow(now()->addHours(26));

        sendTo($this->other)->assertSessionHasNoErrors();

        $requests = InlandRequest::orderBy('id')->get();
        expect($requests[0]->status)->toBe('cancelled')
            ->and($requests[0]->cancelled_at)->not->toBeNull()
            ->and($requests[1]->status)->toBe('pending')
            ->and($requests[1]->reply_due_at->equalTo(now()->addHours(24)))->toBeTrue()
            ->and($this->car->inlandRequest()->sole()->id)->toBe($requests[1]->id);

        expect(ActivityLog::where('field', 'inland.request')->latest('id')->first()->only('old_value', 'new_value'))
            ->toBe(['old_value' => 'Global Autos', 'new_value' => 'HBI Co.']);
    });

    it('is refused once the request is approved', function () {
        atInland($this->car);
        sendTo($this->company);
        inlandPost('reply');

        sendTo($this->other)->assertSessionHasErrors('inland');
        expect(InlandRequest::count())->toBe(1);
    });
});

describe('the reply', function () {
    it('records the approval', function () {
        atInland($this->car);
        sendTo($this->company);
        Carbon::setTestNow(now()->addHours(3));

        inlandPost('reply')->assertSessionHas('toast.key', 'inland.toast.replied');

        $request = $this->car->inlandRequest()->sole();
        expect($request->status)->toBe('replied')
            ->and($request->approval_status)->toBe('approved')
            ->and($request->replied_at->equalTo(now()))->toBeTrue();
    });

    it('still counts after the request timed out', function () {
        atInland($this->car);
        sendTo($this->company);
        Carbon::setTestNow(now()->addHours(25));
        app(InlandRequests::class)->timeOutOverdue();

        inlandPost('reply')->assertSessionHasNoErrors();

        expect($this->car->inlandRequest()->sole()->isApproved())->toBeTrue();
    });

    it('needs a request first', function () {
        atInland($this->car);

        inlandPost('reply')->assertSessionHasErrors('inland');
    });
});

describe('arrival at the yard', function () {
    it('records when and where, and approves a request never answered', function () {
        atInland($this->car);
        sendTo($this->company);

        inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.key', 'inland.toast.arrived');

        $request = $this->car->inlandRequest()->sole();
        expect($request->isApproved())->toBeTrue()
            ->and($request->receiver_at)->not->toBeNull()
            ->and($this->car->fresh()->yard_id)->toBe($this->yard->id)
            ->and(ActivityLog::where('field', 'inland.arrival')->sole()->new_value)->toBe('Yokohama Yard');
    });

    it('needs a date not in the future and an active yard', function () {
        atInland($this->car);
        sendTo($this->company);
        $this->yard->update(['is_active' => false]);

        inlandPost('arrival', ['received_at' => '2026-12-01', 'yard_id' => $this->yard->id])
            ->assertSessionHasErrors(['received_at', 'yard_id']);
    });

    it('needs a request first', function () {
        atInland($this->car);

        inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id])
            ->assertSessionHasErrors('inland');
    });
});

describe('timeouts', function () {
    it('flips requests with no reply after 24 hours, and only those', function () {
        atInland($this->car);
        sendTo($this->company);
        $replied = Car::factory()->create()->inlandRequests()->create([
            'inland_company_id' => $this->other->id, 'party_mode' => 'same_company', 'channel' => 'phone',
            'status' => 'replied', 'approval_status' => 'approved',
            'requested_at' => now()->subDay(), 'reply_due_at' => now()->subHour(),
        ]);

        Carbon::setTestNow(now()->addHours(23));
        $this->artisan('flow:inland-timeouts')->expectsOutputToContain('0 inland request(s) timed out.')->assertSuccessful();

        Carbon::setTestNow(now()->addHours(2));
        $this->artisan('flow:inland-timeouts')->expectsOutputToContain('1 inland request(s) timed out.')->assertSuccessful();

        $request = $this->car->inlandRequest()->sole();
        expect($request->status)->toBe('timed_out')
            ->and($request->timed_out_at)->not->toBeNull()
            ->and($request->isOverdue())->toBeTrue()
            ->and($replied->fresh()->status)->toBe('replied')
            ->and(ActivityLog::where('field', 'inland.timeout')->sole()->new_value)->toBe('Global Autos');
    });

    it('runs every 15 minutes', function () {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'flow:inland-timeouts'));

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('*/15 * * * *');
    });
});

describe('completing Inland', function () {
    it('needs the request, the arrival and the yard', function () {
        atInland($this->car);

        $this->actingAs($this->user)->post(route('cars.stages.complete', ['car' => $this->car, 'stage' => 'inland']))
            ->assertSessionHasErrors('stage');

        sendTo($this->company);
        inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id]);

        $this->actingAs($this->user)->post(route('cars.stages.complete', ['car' => $this->car, 'stage' => 'inland']))
            ->assertSessionHasNoErrors();

        expect($this->car->fresh()->completions()->where('stage', 'inland')->exists())->toBeTrue()
            ->and($this->car->exportCert->fresh()->in_land_transport)->toBe('done');
    });

    it('closes the request: no more changes once Inland is done', function () {
        atInland($this->car);
        sendTo($this->company);
        inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id]);
        $this->actingAs($this->user)->post(route('cars.stages.complete', ['car' => $this->car, 'stage' => 'inland']));

        sendTo($this->other)->assertSessionHasErrors('inland');
    });
});

describe('what the screens get', function () {
    it('gives the drawer the request, companies and yards', function () {
        atInland($this->car);
        sendTo($this->company);
        Carbon::setTestNow(now()->addHours(26));

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.inland.status', 'requested')
                ->where('drawer.inland.company', 'Global Autos')
                ->where('drawer.inland.mode', 'same_company')
                ->where('drawer.inland.hoursSinceRequest', 26)
                ->where('drawer.inland.overdue', true)
                ->has('drawer.inland.companies', 2)
                ->where('drawer.inland.yards.0.name', 'Yokohama Yard'));
    });

    it('shows no inland panel for a car before Inland with no request', function () {
        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.inland', null));
    });

    it('puts source, company and pill on the Board card at Inland', function () {
        atInland($this->car);
        sendTo($this->company);
        inlandPost('reply');

        $this->actingAs($this->user)->get(route('board'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cars.0.stage', 'inland')
                ->where('cars.0.inland', [
                    'source' => 'auction_site', 'company' => 'Global Autos', 'status' => 'approved', 'overdue' => false,
                ]));
    });

    it('shows the status as each step happens', function (array $steps, string $status) {
        atInland($this->car);
        foreach ($steps as $step) {
            match ($step) {
                'send' => sendTo($this->company),
                'reply' => inlandPost('reply'),
                'arrival' => inlandPost('arrival', ['received_at' => '2026-11-20', 'yard_id' => $this->yard->id]),
            };
        }

        expect(InlandRequest::progressOf($this->car->inlandRequest()->first()))->toBe($status);
    })->with([
        'nothing yet' => [[], 'not_sent'],
        'sent' => [['send'], 'requested'],
        'approved' => [['send', 'reply'], 'approved'],
        'arrived' => [['send', 'arrival'], 'received'],
    ]);
});
