<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\LookupEntryRequest;
use App\Support\Lookups\LookupRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Account > Lists (admins): the reference lists cars choose from. Entries
 * are switched off rather than deleted, so cars keep their values.
 */
class LookupController extends Controller
{
    public function index(?string $list = null): Response|RedirectResponse
    {
        Gate::authorize('manage-lookups');

        if ($list === null) {
            return to_route('lookups.index', ['list' => LookupRegistry::keys()[0]]);
        }

        $definition = LookupRegistry::get($list);

        return Inertia::render('settings/Lists', [
            'lists' => collect(LookupRegistry::definitions())
                ->map(fn (array $def, string $key) => [
                    'key' => $key,
                    'count' => $def['model']::query()->count(),
                ])
                ->values(),
            'list' => $list,
            'fields' => collect($definition['fields'])
                ->map(fn (array $spec, string $name) => [
                    'name' => $name,
                    'type' => $spec['type'],
                    'required' => (bool) ($spec['required'] ?? false),
                ])
                ->values(),
            'options' => LookupRegistry::options($list),
            'entries' => LookupRegistry::entries($list),
        ]);
    }

    public function store(LookupEntryRequest $request, string $list): RedirectResponse
    {
        $model = LookupRegistry::get($list)['model'];

        $model::query()->create([...$request->validated(), 'is_active' => true]);

        return to_route('lookups.index', ['list' => $list]);
    }

    public function update(LookupEntryRequest $request, string $list, int $entry): RedirectResponse
    {
        $model = LookupRegistry::get($list)['model'];

        $model::query()->findOrFail($entry)->update($request->validated());

        return to_route('lookups.index', ['list' => $list]);
    }
}
