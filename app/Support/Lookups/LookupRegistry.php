<?php

namespace App\Support\Lookups;

use App\Models\AuctionSite;
use App\Models\CarModel;
use App\Models\Country;
use App\Models\Dealer;
use App\Models\InlandCompany;
use App\Models\InspectionCompany;
use App\Models\Make;
use App\Models\Port;
use App\Models\ShippingAgent;
use App\Models\Yard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The reference lists admins edit under Account > Lists, and the fields
 * each one has. The page, the validation and the tests all read this, so a
 * new list is one entry here plus its migration and model.
 *
 * Field types: text, email, boolean, select (static `options`, or `source`
 * naming another list whose active entries are the choices).
 */
final class LookupRegistry
{
    /**
     * @return array<string, array{model: class-string<Model>, fields: array<string, array<string, mixed>>, unique_with?: list<string>, order?: list<string>}>
     */
    public static function definitions(): array
    {
        $name = ['type' => 'text', 'required' => true, 'max' => 255];

        return [
            'dealers' => [
                'model' => Dealer::class,
                'fields' => [
                    'name' => $name,
                    'country_id' => ['type' => 'select', 'source' => 'countries'],
                    'contact_name' => ['type' => 'text', 'max' => 255],
                    'email' => ['type' => 'email', 'max' => 255],
                    'phone' => ['type' => 'text', 'max' => 40],
                ],
            ],
            'makes' => [
                'model' => Make::class,
                'fields' => ['name' => $name],
            ],
            'car_models' => [
                'model' => CarModel::class,
                'fields' => [
                    'make_id' => ['type' => 'select', 'source' => 'makes', 'required' => true],
                    'name' => $name,
                    'model_code' => ['type' => 'text', 'max' => 40],
                ],
                'unique_with' => ['make_id'],
                'order' => ['make_id', 'name'],
            ],
            'countries' => [
                'model' => Country::class,
                'fields' => [
                    'name' => $name,
                    'inspection_required' => ['type' => 'boolean'],
                ],
            ],
            'ports' => [
                'model' => Port::class,
                'fields' => [
                    'name' => $name,
                    'kind' => ['type' => 'select', 'options' => Port::KINDS, 'required' => true],
                    'country_id' => ['type' => 'select', 'source' => 'countries'],
                ],
                'unique_with' => ['kind'],
                'order' => ['kind', 'name'],
            ],
            'auction_sites' => [
                'model' => AuctionSite::class,
                'fields' => ['name' => $name],
            ],
            'shipping_agents' => [
                'model' => ShippingAgent::class,
                'fields' => ['name' => $name],
            ],
            'yards' => [
                'model' => Yard::class,
                'fields' => ['name' => $name],
            ],
            'inland_companies' => [
                'model' => InlandCompany::class,
                'fields' => [
                    'name' => $name,
                    'email' => ['type' => 'email', 'max' => 255],
                    'phone' => ['type' => 'text', 'max' => 40],
                    'channel' => ['type' => 'select', 'options' => InlandCompany::CHANNELS, 'required' => true],
                ],
            ],
            'inspection_companies' => [
                'model' => InspectionCompany::class,
                'fields' => [
                    'name' => $name,
                    'country_id' => ['type' => 'select', 'source' => 'countries'],
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * @return array{model: class-string<Model>, fields: array<string, array<string, mixed>>, unique_with?: list<string>, order?: list<string>}
     */
    public static function get(string $key): array
    {
        return self::definitions()[$key] ?? abort(404);
    }

    /**
     * Validation rules for one list. `$ignoreId` is the entry being edited.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $key, array $input, ?int $ignoreId = null): array
    {
        $definition = self::get($key);
        $table = (new $definition['model'])->getTable();
        $rules = [];

        foreach ($definition['fields'] as $field => $spec) {
            $required = ($spec['required'] ?? false) ? 'required' : 'nullable';

            $rules[$field] = match ($spec['type']) {
                'boolean' => ['boolean'],
                'email' => [$required, 'string', 'email', 'max:'.($spec['max'] ?? 255)],
                'select' => isset($spec['source'])
                    ? [$required, 'integer', Rule::exists((new (self::get($spec['source'])['model']))->getTable(), 'id')]
                    : [$required, 'string', Rule::in($spec['options'])],
                default => [$required, 'string', 'max:'.($spec['max'] ?? 255)],
            };
        }

        $unique = Rule::unique($table, 'name')->ignore($ignoreId);

        foreach ($definition['unique_with'] ?? [] as $column) {
            $unique->where($column, $input[$column] ?? null);
        }

        $rules['name'][] = $unique;
        $rules['is_active'] = ['sometimes', 'boolean'];

        return $rules;
    }

    /**
     * The entries of one list, active first, for the admin page.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function entries(string $key): Collection
    {
        $definition = self::get($key);
        $columns = ['id', ...array_keys($definition['fields']), 'is_active'];

        $query = $definition['model']::query()->select($columns)->orderByDesc('is_active');

        foreach ($definition['order'] ?? ['name'] as $column) {
            $query->orderBy($column);
        }

        return $query->get()->map(fn (Model $entry) => $entry->only($columns));
    }

    /**
     * Choices for the select fields of one list: static options, or the
     * entries of the list a field points at. Switched-off entries are
     * included (flagged), so an entry that still points at one shows it.
     *
     * @return array<string, list<array{value: int|string, label: string, active: bool}>>
     */
    public static function options(string $key): array
    {
        $options = [];

        foreach (self::get($key)['fields'] as $field => $spec) {
            if ($spec['type'] !== 'select') {
                continue;
            }

            $options[$field] = isset($spec['source'])
                ? self::get($spec['source'])['model']::query()
                    ->orderByDesc('is_active')
                    ->orderBy('name')
                    ->get(['id', 'name', 'is_active'])
                    ->map(fn (Model $entry) => [
                        'value' => $entry->getKey(),
                        'label' => $entry->getAttribute('name'),
                        'active' => (bool) $entry->getAttribute('is_active'),
                    ])
                    ->all()
                : array_map(fn (string $value) => ['value' => $value, 'label' => $value, 'active' => true], $spec['options']);
        }

        return $options;
    }
}
