<?php

namespace Database\Seeders;

use App\Actions\Cars\CreateCar;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\Port;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data for local use (PLAN.md step 37): the design's fictional team
 * and 40 sample cars spread over the stages, with cancelled and completed
 * examples. Every name here comes from the design file; nothing comes from
 * the shared otoz database.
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

    /** Design DEALERS with the country each serves. */
    private const DEALERS = [
        'Rehan Motors' => 'Pakistan', 'Karachi Auto Hub' => 'Pakistan', 'Mombasa Trade' => 'Kenya',
        'Kingston Cars' => 'Jamaica', 'Nairobi Autos' => 'Kenya', 'Basseterre Motors' => 'Saint Kitts and Nevis',
        'Dar Auto Link' => 'Tanzania', 'Southampton Imports' => 'United Kingdom',
    ];

    private const AUCTIONS = ['USS Tokyo', 'USS Nagoya', 'TAA Kinki', 'HAA Kobe', 'JU Aichi', 'iAuc'];

    private const DESTS = ['Pakistan', 'Pakistan', 'Pakistan', 'Kenya', 'Kenya', 'Jamaica', 'Tanzania', 'United Kingdom', 'Saint Kitts and Nevis', 'Pakistan'];

    /** Design DIST: board position of the first 30 cars (Inland is position 2). */
    private const DIST = [0, 0, 0, 1, 1, 2, 2, 3, 3, 3, 3, 3, 3, 3, 4, 4, 5, 5, 5, 6, 6, 6, 6, 6, 7, 7, 8, 9, 10, 10];

    /** Design lifecycle examples for cars 32-39: status, board position, reason. */
    private const LIFECYCLE = [
        [Car::LIFECYCLE_CANCELLED, 1, 'Customer withdrew'],
        [Car::LIFECYCLE_CANCELLED, 3, 'Auction payment failed'],
        [Car::LIFECYCLE_ACTIVE, 4, null],
        [Car::LIFECYCLE_PARTIAL, 10, null],
        [Car::LIFECYCLE_PARTIAL, 10, null],
        [Car::LIFECYCLE_FULLY, 10, null],
        [Car::LIFECYCLE_FULLY, 10, null],
        [Car::LIFECYCLE_FULLY, 10, null],
    ];

    private int $seed = 913;

    public function run(CreateCar $createCar): void
    {
        if (Car::query()->where('folder_no', '26-890')->exists()) {
            $this->command?->info('Demo data is already there.');

            return;
        }

        $team = [];

        foreach (self::TEAM as $i => [$name, $title, $office]) {
            $user = User::query()->firstOrCreate(
                ['email' => strtolower(str_replace(' ', '.', $name)).'@demo.test'],
                ['name' => $name, 'title' => $title, 'office' => $office, 'password' => 'password'],
            );
            $user->forceFill(['email_verified_at' => now(), 'is_admin' => $i === 0])->save();
            $team[] = $user;
        }

        foreach (self::DEALERS as $name => $country) {
            Dealer::query()->firstOrCreate(['name' => $name], ['country_id' => Country::where('name', $country)->value('id')]);
        }

        foreach (self::AUCTIONS as $name) {
            AuctionSite::query()->firstOrCreate(['name' => $name]);
        }

        $models = CarModel::query()->get();
        $dealers = Dealer::query()->whereIn('name', array_keys(self::DEALERS))->get();
        $auctions = AuctionSite::query()->whereIn('name', self::AUCTIONS)->pluck('id');
        $loadPort = Port::query()->where('kind', Port::KIND_LOAD)->value('id');

        for ($i = 0; $i < 40; $i++) {
            $model = $models[$this->pick($models->count())];
            $country = Country::where('name', self::DESTS[$this->pick(count(self::DESTS))])->first();
            [$life, $position, $reason] = self::LIFECYCLE[$i - 32] ?? [Car::LIFECYCLE_ACTIVE, self::DIST[$i] ?? $this->pick(7), null];

            $car = $createCar->handle([
                'folder_no' => '26-'.(890 + $i),
                'reference_no' => 'REF-'.(2400 + $i),
                'chassis_no' => $model->model_code.'-'.(1000000 + $this->pick(8999999)),
                'lot_no' => (string) (10000 + $this->pick(89999)),
                'make_id' => $model->make_id,
                'car_model_id' => $model->id,
                'model_code' => $model->model_code,
                'registration_year' => 2016 + $this->pick(7),
                'destination_country_id' => $country?->id,
                'load_port_id' => $loadPort,
                'dealer_id' => $dealers->firstWhere('country_id', $country?->id)?->id ?? $dealers->first()?->id,
                'auction_site_id' => $auctions[$this->pick($auctions->count())] ?? null,
                'purchase_source' => 'auction_site',
                'purchase_date' => now()->subDays(10 + $i)->toDateString(),
                'purchase_price' => (600 + $this->pick(2400)) * 1000,
                'purchase_currency' => 'JPY',
            ], $team[2]);

            // Board position → stage number: Inland (2) sits inside Data Entry.
            $stage = $position <= 1 ? $position : ($position === 2 ? 1 : $position - 1);
            $days = $life === Car::LIFECYCLE_ACTIVE ? $this->pick(5) + ($position === 3 ? $this->pick(8) : 0) : 20 + ($i - 32) * 7;

            $car->forceFill([
                'current_stage' => $stage,
                'stage_entered_at' => now()->subDays($days),
                'owner_id' => $team[[2, 2, 3, 1, 2, 5, 6, 7, 7, 3, 0][$position]]->id,
                'lifecycle_status' => $life,
                'cancel_reason' => $reason,
                'cancelled_at' => $life === Car::LIFECYCLE_CANCELLED ? now()->subDays($days) : null,
                'cancelled_at_stage' => $life === Car::LIFECYCLE_CANCELLED ? $stage : null,
            ])->save();
        }

        $this->command?->info('Demo data added: 8 people (password: password) and 40 cars.');
    }

    /** The design's seeded random numbers, so every run gives the same cars. */
    private function pick(int $n): int
    {
        $this->seed = ($this->seed * 1664525 + 1013904223) % 4294967296;

        return (int) floor($this->seed / 4294967296 * max($n, 1));
    }
}
