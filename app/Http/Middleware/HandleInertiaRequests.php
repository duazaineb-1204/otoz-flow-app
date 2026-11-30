<?php

namespace App\Http\Middleware;

use App\Models\Car;
use App\Models\Invitation;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Services\Flow\Query\CarDetailsQuery;
use App\Support\AlertFeed;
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
                'can' => [
                    'manageTeam' => (bool) $request->user()?->can('viewAny', Invitation::class),
                    'manageLookups' => (bool) $request->user()?->can('manage-lookups'),
                ],
            ],
            'preferences' => Preferences::for($request),
            // The 11 steps (StageCatalog is the only definition).
            'stages' => StageCatalog::toArray(),
            'railCollapsed' => $request->cookie('rail_collapsed') === 'true',
            // The rail's count badges (design): a few small counts.
            'railCounts' => fn () => $this->railCounts($request),
            // One alert state for the bell, the rail's Alerts badge and
            // Today's critical banner; the layout polls only this prop.
            'alertState' => fn () => $request->user() ? AlertFeed::for($request->user()) : null,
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

    /**
     * @return array<string, int>
     */
    private function railCounts(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        $active = Car::query()->where('lifecycle_status', Car::LIFECYCLE_ACTIVE);

        return [
            'board' => (clone $active)->count(),
            'finance' => (clone $active)->where('current_stage', StageCatalog::get(StageCatalog::FINANCE)->number)->count(),
            'intercom' => TaskAssignee::query()->where('user_id', $user->id)
                ->where('status', '!=', TaskAssignee::COMPLETED)
                ->whereHas('task', fn ($q) => $q->where('status', Task::OPEN))->count(),
        ];
    }
}
