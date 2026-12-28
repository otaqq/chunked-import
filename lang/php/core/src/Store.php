<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

/**
 * Keeps the states of imports, in the same database as the imported rows.
 */
interface Store
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function create(string|int $owner, int $total, array $meta = []): State;

    /**
     * null if missing, expired or owned by someone else.
     */
    public function find(string $id, string|int $owner): ?State;

    /**
     * The owner's imports, oldest first.
     *
     * @return list<State>
     */
    public function of(string|int $owner): array;

    public function put(State $state): void;

    public function delete(State $state): void;

    /**
     * Run a callback with the latest state, in a transaction that covers both the state and the imported rows, while other
     * calls for the same import wait. An exception rolls everything back. null if the import is gone.
     *
     * @template T
     *
     * @param  callable(State): T  $callback
     * @return T|null
     */
    public function locked(State $state, callable $callback): mixed;
}
