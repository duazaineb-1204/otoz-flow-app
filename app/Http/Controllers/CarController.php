<?php

namespace App\Http\Controllers;

use App\Actions\Cars\CreateCar;
use App\Actions\Cars\UpdateCarIdentity;
use App\Http\Requests\Cars\StoreCarRequest;
use App\Http\Requests\Cars\UpdateCarIdentityRequest;
use App\Models\AuctionSite;
use App\Models\Car;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\Make;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\Yard;
use App\Support\FolderNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CarController extends Controller
{
    /**
     * What the Add Car form offers: the next free folder number and the
     * active entries of each list. Loaded when the form opens, so it works
     * from any page.
     */
    public function create(): JsonResponse
    {
        Gate::authorize('create', Car::class);

        $pairs = fn (string $model) => $model::query()->active()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Model $entry) => ['value' => $entry->getKey(), 'label' => $entry->getAttribute('name')]);
        $keyed = fn (array $list) => collect($list)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values();

        return response()->json([
            'nextFolderNo' => FolderNumber::next(),
            'makes' => $pairs(Make::class),
            'models' => CarModel::query()->active()->orderBy('name')->get(['id', 'make_id', 'name', 'model_code']),
            'countries' => Country::query()->active()->orderBy('name')->get(['id', 'name', 'inspection_required']),
            'dealers' => $pairs(Dealer::class),
            'auctionSites' => $pairs(AuctionSite::class),
            'shippingAgents' => $pairs(ShippingAgent::class),
            'yards' => $pairs(Yard::class),
            'loadPorts' => Port::query()->active()->where('kind', Port::KIND_LOAD)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Port $port) => ['value' => $port->id, 'label' => $port->name]),
            'currencies' => array_keys(config('flow.currencies')),
            'defaultCurrency' => config('flow.default_currency'),
            'purchaseSources' => $keyed(config('flow.purchase_sources')),
            'fuelTypes' => $keyed(config('flow.fuel_types')),
            'transmissions' => $keyed(config('flow.transmissions')),
            'steering' => $keyed(config('flow.steering')),
            'drive' => $keyed(config('flow.drive')),
            'accessories' => $keyed(config('flow.accessories')),
        ]);
    }

    public function updateIdentity(UpdateCarIdentityRequest $request, Car $car, UpdateCarIdentity $update): RedirectResponse
    {
        $update->handle($car, $request->validated());

        return back()->with('toast', [
            'key' => 'drawer.identitySaved',
            'params' => ['folder' => $car->folder_no],
        ]);
    }

    public function store(StoreCarRequest $request, CreateCar $createCar): RedirectResponse
    {
        $car = $createCar->handle($request->validated(), $request->user());

        return back()->with('toast', [
            'key' => 'addCar.added',
            'params' => ['folder' => $car->folder_no],
        ]);
    }
}
