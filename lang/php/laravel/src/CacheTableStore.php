<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use LogicException;
use Otaqq\ChunkedImport\State;
use Otaqq\ChunkedImport\Store;

/**
 * Keeps imports in Laravel's cache table, so no migration is needed. Keys are chunked-import:{sha1 of the owner}:{id}.
 */
final class CacheTableStore implements Store
{
    private const PREFIX = 'chunked-import:';

    private readonly DatabaseStore $store;

    /**
     * @param  string  $table  Table of the cache store
     * @param  int  $lifetime  Seconds
     */
    public function __construct(private readonly Repository $cache, private readonly string $table, private readonly int $lifetime)
    {
        $store = $cache->getStore();
        if (! $store instanceof DatabaseStore) {
            throw new LogicException('chunked-import.store must be a cache store with the database driver, because the progress is committed together with the imported rows.');
        }
        $this->store = $store;
    }

    public function create(string|int $owner, int $total, array $meta = []): State
    {
        $this->rows(self::PREFIX)->where('expiration', '<=', now()->getTimestamp())->delete();
        $state = new State((string) Str::uuid7(), (string) $owner, $total, $meta);
        $this->put($state);

        return $state;
    }

    public function find(string $id, string|int $owner): ?State
    {
        return Str::isUuid($id) ? $this->get(self::key(strtolower($id), $owner)) : null;
    }

    public function of(string|int $owner): array
    {
        $prefix = $this->store->getPrefix();
        $keys = $this->rows(self::key('', $owner))->pluck('key')->map(fn (string $key) => substr($key, strlen($prefix)));

        // UUIDv7 sorts by time
        return $keys->sort()->map($this->get(...))->filter()->values()->all();
    }

    public function put(State $state): void
    {
        $this->cache->put(self::key($state->id, $state->owner), $state->toArray(), $this->lifetime);
    }

    public function delete(State $state): void
    {
        $this->cache->forget(self::key($state->id, $state->owner));
    }

    public function locked(State $state, callable $callback): mixed
    {
        $key = self::key($state->id, $state->owner);

        return $this->connection()->transaction(function () use ($key, $callback): mixed {
            // Locks the row on every database (SQLite has no SELECT ... FOR UPDATE) until the transaction ends, also when the process is killed
            $this->connection()->table($this->table)->where('key', $this->store->getPrefix().$key)->update(['expiration' => $this->connection()->raw('expiration')]);
            $state = $this->get($key);

            return $state ? $callback($state) : null;
        });
    }

    private function get(string $key): ?State
    {
        $values = $this->cache->get($key);

        return is_array($values) ? State::fromArray($values) : null;
    }

    private function rows(string $prefix): Builder
    {
        $query = $this->connection()->table($this->table);
        $like = preg_replace('/[!%_]/', '!$0', $this->store->getPrefix().$prefix).'%';

        return $query->whereRaw($query->getGrammar()->wrap('key')." like ? escape '!'", [$like]);
    }

    private function connection(): ConnectionInterface
    {
        return $this->store->getConnection();
    }

    private static function key(string $id, string|int $owner): string
    {
        return self::PREFIX.sha1((string) $owner).':'.$id;
    }
}
