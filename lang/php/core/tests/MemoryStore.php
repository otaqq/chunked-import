<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Tests;

use Otaqq\ChunkedImport\State;
use Otaqq\ChunkedImport\Store;
use Throwable;

/**
 * States in memory; an exception in locked() restores them, like a rollback.
 */
final class MemoryStore implements Store
{
    /** @var array<string, array<string, mixed>> */
    private array $states = [];

    public function create(string|int $owner, int $total, array $meta = []): State
    {
        $state = new State((string) (count($this->states) + 1), (string) $owner, $total, $meta);
        $this->put($state);

        return $state;
    }

    public function find(string $id, string|int $owner): ?State
    {
        $values = $this->states[$id] ?? null;

        return $values && $values['owner'] === (string) $owner ? State::fromArray($values) : null;
    }

    public function of(string|int $owner): array
    {
        return array_values(array_filter(array_map(fn ($id) => $this->find((string) $id, $owner), array_keys($this->states))));
    }

    public function put(State $state): void
    {
        $this->states[$state->id] = $state->toArray();
    }

    public function delete(State $state): void
    {
        unset($this->states[$state->id]);
    }

    public function locked(State $state, callable $callback): mixed
    {
        $before = $this->states;
        $latest = $this->find($state->id, $state->owner);
        try {
            return $latest ? $callback($latest) : null;
        } catch (Throwable $e) {
            $this->states = $before;
            throw $e;
        }
    }
}
