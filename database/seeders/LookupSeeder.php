<?php

namespace Database\Seeders;

use App\Models\AuctionSite;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\InlandCompany;
use App\Models\InspectionCompany;
use App\Models\Make;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\Yard;
use Illuminate\Database\Seeder;

/**
 * The starting reference lists. Safe to run again: it only adds what is
 * missing and never changes or switches off what admins edited.
 *
 *   php artisan db:seed --class=LookupSeeder
 *
 * Sources: the reference app's config and controller lists, and for yards,
 * ports and car models (which lived in otoz.ai's database) the design.
 * Dealers are left empty on purpose: they are real customers, added by an
 * admin under Account > Lists.
 */
class LookupSeeder extends Seeder
{
    /** Destination countries that need a pre-export inspection (reference). */
    private const INSPECTION_COUNTRIES = ['Pakistan', 'Jamaica', 'Kenya', 'Saint Kitts and Nevis'];

    /** Japanese ports of loading (design). */
    private const LOAD_PORTS = ['Yokohama', 'Nagoya', 'Kobe', 'Osaka'];

    /** Destination ports by country (design). */
    private const DESTINATION_PORTS = [
        'Pakistan' => 'Karachi',
        'Kenya' => 'Mombasa',
        'Jamaica' => 'Kingston',
        'Tanzania' => 'Dar es Salaam',
        'United Kingdom' => 'Southampton',
        'Saint Kitts and Nevis' => 'Basseterre',
    ];

    /** Pre-export inspection companies and the country each covers (reference). */
    private const INSPECTION_COMPANIES = [
        'EAA' => 'Saint Kitts and Nevis',
        'QISJ' => 'Kenya',
        'ATJ' => 'Jamaica',
        'JEVIC' => 'Pakistan',
    ];

    /** Reference: config/flow.php inspection_failure.auction_sites. */
    private const AUCTION_SITES = ['iAuc', 'USS', 'As Net'];

    /** Reference: allowedShippingPartnerNames(). */
    private const SHIPPING_AGENTS = [
        'Cirrus Shipping Line', 'Daiwa Shipping Line', 'FWT', 'Global Autos',
        'HBI Co.', 'Knot Shipping Line', 'M3 Logistics',
    ];

    /** Reference: config/flow.php inland_companies. */
    private const INLAND_COMPANIES = [
        'Cirrus Shipping Line', 'Daiwa Shipping Line', 'FWT', 'Global Autos',
        'HBI Co.', 'Knot Shipping Line', 'M3 Logistics',
    ];

    /** Design: yards near the load ports. */
    private const YARDS = ['Yokohama Daikoku', 'Kobe Rokko', 'Nagoya Tobishima'];

    /** Design: make => [model => model code]. */
    private const MODELS = [
        'Toyota' => [
            'Aqua' => 'NHP10', 'Prius' => 'ZVW30', 'Corolla Fielder' => 'NZE161',
            'Hiace' => 'TRH200', 'Yaris' => 'MXPA10', 'Land Cruiser Prado' => 'TRJ150',
        ],
        'Honda' => ['Fit' => 'GK3', 'Vezel' => 'RU1'],
        'Nissan' => ['Note' => 'E12', 'X-Trail' => 'NT32'],
        'Suzuki' => ['Alto' => 'HA36S'],
        'Mazda' => ['CX-5' => 'KF2P'],
        'Daihatsu' => ['Mira' => 'LA350S'],
        'Subaru' => ['Impreza' => 'GT3'],
    ];

    public function run(): void
    {
        foreach (require database_path('data/countries.php') as $name) {
            Country::firstOrCreate(
                ['name' => $name],
                ['inspection_required' => in_array($name, self::INSPECTION_COUNTRIES, true)],
            );
        }

        $japan = Country::firstOrCreate(['name' => 'Japan']);

        foreach (self::LOAD_PORTS as $name) {
            Port::firstOrCreate(
                ['name' => $name, 'kind' => Port::KIND_LOAD],
                ['country_id' => $japan->id],
            );
        }

        foreach (self::DESTINATION_PORTS as $country => $name) {
            Port::firstOrCreate(
                ['name' => $name, 'kind' => Port::KIND_DESTINATION],
                ['country_id' => Country::where('name', $country)->value('id')],
            );
        }

        foreach (self::INSPECTION_COMPANIES as $name => $country) {
            InspectionCompany::firstOrCreate(
                ['name' => $name],
                ['country_id' => Country::where('name', $country)->value('id')],
            );
        }

        foreach (self::AUCTION_SITES as $name) {
            AuctionSite::firstOrCreate(['name' => $name]);
        }

        foreach (self::SHIPPING_AGENTS as $name) {
            ShippingAgent::firstOrCreate(['name' => $name]);
        }

        foreach (self::INLAND_COMPANIES as $name) {
            InlandCompany::firstOrCreate(['name' => $name], ['channel' => 'both']);
        }

        foreach (self::YARDS as $name) {
            Yard::firstOrCreate(['name' => $name]);
        }

        foreach (self::MODELS as $makeName => $models) {
            $make = Make::firstOrCreate(['name' => $makeName]);

            foreach ($models as $model => $code) {
                CarModel::firstOrCreate(
                    ['make_id' => $make->id, 'name' => $model],
                    ['model_code' => $code],
                );
            }
        }
    }
}
