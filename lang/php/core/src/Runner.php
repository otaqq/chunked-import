<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport;

use InvalidArgumentException;

/**
 * Advances an import by one chunk per call. Every row is checked first; saving begins only after start().
 */
final class Runner
{
    public function __construct(private readonly Store $store, private readonly int $chunk = 100)
    {
        if ($chunk < 1) {
            throw new InvalidArgumentException('The chunk size must be at least 1.');
        }
    }

    /**
     * Check or save the next chunk. The position is committed together with the rows, so a chunk is never saved twice even when a
     * request is retried, sent twice or cut halfway. An import that is not running is returned as it is. null if the import is gone.
     */
    public function step(State $import, ChunkedImport $source): ?State
    {
        $position = 0;
        try {
            return $this->store->locked($import, function (State $state) use ($source, &$position): State {
                $position = $state->position;
                match ($state->phase) {
                    Phase::Checking => $this->check($state, $source),
                    Phase::Saving => $this->save($state, $source),
                    default => null,
                };

                return $state;
            });
        } catch (ImportStopped $e) {
            // The chunk is rolled back. If another request has saved it in the meantime, its result stands
            return $this->stop($import, $e->errors, $position);
        }
    }

    /**
     * Start saving a checked import. Does nothing when saving has already started (double submit).
     */
    public function start(State $import): ?State
    {
        return $this->store->locked($import, function (State $state): State {
            if ($state->phase === Phase::Checked) {
                $state->phase = Phase::Saving;
                $state->position = 0;
                $this->store->put($state);
            }

            return $state;
        });
    }

    /**
     * End a running import that cannot continue, e.g. its file is gone. Rows already saved stay saved.
     *
     * @param  list<string>  $errors
     */
    public function fail(State $import, array $errors): ?State
    {
        return $this->stop($import, $errors);
    }

    private function check(State $state, ChunkedImport $source): void
    {
        array_push($state->errors, ...$source->check($state->position, $this->chunk));
        $this->advance($state, $state->errors ? Phase::Failed : Phase::Checked);
    }

    private function save(State $state, ChunkedImport $source): void
    {
        foreach ($source->save($state->position, $this->chunk) as $action => $count) {
            $state->counts[$action] = ($state->counts[$action] ?? 0) + $count;
        }
        $this->advance($state, Phase::Saved);
    }

    private function advance(State $state, Phase $end): void
    {
        $state->position = min($state->total, $state->position + $this->chunk);
        if ($state->position >= $state->total) {
            $state->phase = $end;
        }
        $this->store->put($state);
    }

    /**
     * @param  list<string>  $errors
     * @param  ?int  $position  Stop only if the import is still here
     */
    private function stop(State $import, array $errors, ?int $position = null): ?State
    {
        return $this->store->locked($import, function (State $state) use ($errors, $position): State {
            if ($state->isRunning() && ($position === null || $state->position === $position)) {
                $state->phase = Phase::Failed;
                $state->errors = $errors;
                $this->store->put($state);
            }

            return $state;
        });
    }
}
