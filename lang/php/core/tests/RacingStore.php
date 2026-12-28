<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Tests;

use Closure;
use Otaqq\ChunkedImport\State;
use Otaqq\ChunkedImport\Store;

/**
 * Runs a callback before the second locked() call, as another request would.
 */
final class RacingStore implements Store
{
    private int $calls = 0;

    public function __construct(private readonly Store $store, private readonly Closure $between) {}

    public function create(string|int $owner, int $total, array $meta = []): State
    {
        return $this->store->create($owner, $total, $meta);
    }

    public function find(string $id, string|int $owner): ?State
    {
        return $this->store->find($id, $owner);
    }

    public function of(string|int $owner): array
    {
        return $this->store->of($owner);
    }

    public function put(State $state): void
    {
        $this->store->put($state);
    }

    public function delete(State $state): void
    {
        $this->store->delete($state);
    }

    public function locked(State $state, callable $callback): mixed
    {
        if (++$this->calls === 2) {
            ($this->between)();
        }

        return $this->store->locked($state, $callback);
    }
}
