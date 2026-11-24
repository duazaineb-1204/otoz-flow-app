<?php

namespace App\Services\Flow;

/**
 * Everything the stage rules look at, as plain data.
 *
 * StageRules never touches the database: a later step builds this from a
 * car and its stage rows, and the tests build it by hand. Field names match
 * the planned columns (PLAN.md 3.3–3.4).
 *
 *   car         columns on `cars` (folder_no, purchase_date, make_id …)
 *   stages      stage key => that stage's fields (car_sale => [...], …)
 *   completed   stage keys with a completion record
 *   documents   document types with at least one file
 *   inland      the open inland request (company_id, party_mode, …)
 *   dispatches  document dispatch records (documents, method, tracking_no …)
 *   reauction   null, 'in_progress' or 'sold'
 */
final readonly class CarState
{
    public const REAUCTION_IN_PROGRESS = 'in_progress';

    public const REAUCTION_SOLD = 'sold';

    /**
     * @param  array<string, mixed>  $car
     * @param  array<string, array<string, mixed>>  $stages
     * @param  list<string>  $completed
     * @param  list<string>  $documents
     * @param  array<string, mixed>  $inland
     * @param  list<array<string, mixed>>  $dispatches
     */
    public function __construct(
        public array $car = [],
        public array $stages = [],
        public array $completed = [],
        public array $documents = [],
        public array $inland = [],
        public array $dispatches = [],
        public ?string $reauction = null,
    ) {}

    /**
     * @param  array{car?: array<string, mixed>, stages?: array<string, array<string, mixed>>, completed?: list<string>, documents?: list<string>, inland?: array<string, mixed>, dispatches?: list<array<string, mixed>>, reauction?: string|null}  $data
     */
    public static function make(array $data = []): self
    {
        return new self(
            $data['car'] ?? [],
            $data['stages'] ?? [],
            $data['completed'] ?? [],
            $data['documents'] ?? [],
            $data['inland'] ?? [],
            $data['dispatches'] ?? [],
            $data['reauction'] ?? null,
        );
    }

    public function field(string $stage, string $field): mixed
    {
        return $this->stages[$stage][$field] ?? null;
    }

    public function carField(string $field): mixed
    {
        return $this->car[$field] ?? null;
    }

    public function isCompleted(string $stage): bool
    {
        return in_array($stage, $this->completed, true);
    }

    public function hasDocument(string $type): bool
    {
        return in_array($type, $this->documents, true);
    }
}
