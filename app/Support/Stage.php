<?php

namespace App\Support;

/**
 * One step a car goes through (see StageCatalog).
 *
 * `number` is the car's `current_stage` value (0–9). Inland has none: it is
 * a board column that runs between Data Entry and Export Cert while the
 * car's current_stage stays 1. `position` is the step's place on the
 * 11-step path the UI shows (0–10) and picks its colour (--st0 … --st10).
 */
final readonly class Stage
{
    /**
     * @param  list<string>  $teams  'JP' (Japan office), 'PK' (Pakistan office)
     */
    public function __construct(
        public string $key,
        public ?int $number,
        public int $position,
        public string $label,
        public string $plain,
        public array $teams,
        public int $targetWorkingDays,
        public ?string $condition = null,
        public bool $alongside = false,
    ) {}

    public function isConditional(): bool
    {
        return $this->condition !== null;
    }

    /**
     * @return array{key: string, number: int|null, position: int, label: string, plain: string, teams: list<string>, target: int, condition: string|null, alongside: bool}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'number' => $this->number,
            'position' => $this->position,
            'label' => $this->label,
            'plain' => $this->plain,
            'teams' => $this->teams,
            'target' => $this->targetWorkingDays,
            'condition' => $this->condition,
            'alongside' => $this->alongside,
        ];
    }
}
