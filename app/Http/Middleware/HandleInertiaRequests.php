<?php

namespace App\Http\Middleware;

use App\Models\Car;
use App\Models\Invitation;
use App\Services\Flow\Query\CarDetailsQuery;
use App\Support\Preferences;
use App\Support\StageCatalog;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                // The bell's badge.
                'unreadAlerts' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
                'can' => [
                    'manageTeam' => (bool) $request->user()?->can('viewAny', Invitation::class),
                    'manageLookups' => (bool) $request->user()?->can('manage-lookups'),
                ],
            ],
            'preferences' => Preferences::for($request),
            // The 11 steps (StageCatalog is the only definition).
            'stages' => StageCatalog::toArray(),
            'railCollapsed' => $request->cookie('rail_collapsed') === 'true',
            // The car drawer: open on any page whose URL has ?car=<id>.
            'drawer' => fn () => $this->drawer($request),
            // A one-off message for the toast: {key, params}, translated in the browser.
            'flash' => [
                'toast' => fn () => $request->session()->get('toast'),
            ],
        ];
    }

    /**
     * The open car, when the URL asks for one (?car=<id>) and the viewer may
     * see it. A missing or closed-off car just leaves the drawer shut.
     *
     * @return array<string, mixed>|null
     */
    private function drawer(Request $request): ?array
    {
        $id = $request->query('car');
        $user = $request->user();

        if ($user === null || ! is_string($id) || ! ctype_digit($id)) {
            return null;
        }

        $car = Car::find((int) $id);

        return $car !== null && $user->can('view', $car) ? CarDetailsQuery::for($car) : null;
    }
}
