<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

/**
 * Progress of one import.
 */
final class State
{
    /**
     * @param  array<string, mixed>  $meta  Anything needed to read the rows again (a path, an encoding); scalars and arrays only
     * @param  array<string, int>  $counts  Rows saved so far per action
     * @param  list<string>  $errors
     */
    public function __construct(
        public readonly string $id,
        public readonly string $owner,
        public readonly int $total,
        public readonly array $meta = [],
        public Phase $phase = Phase::Checking,
        public int $position = 0,
        public array $counts = [],
        public array $errors = [],
    ) {}

    /**
     * @param  array<string, mixed>  $values  From toArray()
     */
    public static function fromArray(array $values): self
    {
        return new self(...[...$values, 'phase' => Phase::from($values['phase'])]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'phase' => $this->phase->value];
    }

    /**
     * Whether there are chunks left to process.
     */
    public function isRunning(): bool
    {
        return $this->phase === Phase::Checking || $this->phase === Phase::Saving;
    }

    /**
     * Whether saving has started and has not failed. Keep these when old imports are cleaned up, so they can be continued.
     */
    public function isUnfinished(): bool
    {
        return $this->phase === Phase::Saving || $this->phase === Phase::Saved;
    }

    public function savedRows(): int
    {
        return array_sum($this->counts);
    }

    /**
     * The response of a step request.
     *
     * @return array{phase: string, position: int, total: int, running: bool}
     */
    public function progress(): array
    {
        return ['phase' => $this->phase->value, 'position' => $this->position, 'total' => $this->total, 'running' => $this->isRunning()];
    }
}
