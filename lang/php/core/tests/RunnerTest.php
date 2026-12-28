<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Tests;

use InvalidArgumentException;
use Otaqq\ChunkedImport\ChunkedImport;
use Otaqq\ChunkedImport\ImportStopped;
use Otaqq\ChunkedImport\Phase;
use Otaqq\ChunkedImport\Runner;
use Otaqq\ChunkedImport\State;
use PHPUnit\Framework\TestCase;

final class RunnerTest extends TestCase
{
    private MemoryStore $store;

    private Runner $runner;

    protected function setUp(): void
    {
        $this->store = new MemoryStore;
        $this->runner = new Runner($this->store, 100);
    }

    public function test_checks_every_row_then_waits_then_saves_every_row_once(): void
    {
        $source = new Numbers(250);
        $import = $this->store->create('ann', 250);

        $this->assertSame([[100, true], [200, true], [250, false]], $this->steps($import, $source, 3));
        $this->assertSame(Phase::Checked, $this->latest($import)->phase);
        $this->assertSame([], $source->saved);

        $this->runner->step($import, $source);
        $this->assertSame(Phase::Checked, $this->latest($import)->phase, 'nothing is saved before start()');

        $this->assertSame(Phase::Saving, $this->runner->start($import)?->phase);
        $this->assertSame([[100, true], [200, true], [250, false], [250, false]], $this->steps($import, $source, 4));
        $this->assertSame(Phase::Saved, $this->latest($import)->phase);
        $this->assertSame(range(0, 249), $source->saved);
        $this->assertSame(['create' => 250], $this->latest($import)->counts);
        $this->assertSame(250, $this->latest($import)->savedRows());
    }

    public function test_collects_the_errors_of_every_chunk_before_failing(): void
    {
        $source = new Numbers(250, [5, 240]);
        $import = $this->store->create('ann', 250);
        $this->steps($import, $source, 3);

        $this->assertSame(Phase::Failed, $this->latest($import)->phase);
        $this->assertSame(['invalid: 5', 'invalid: 240'], $this->latest($import)->errors);
        $this->assertSame(Phase::Failed, $this->runner->start($import)?->phase);
    }

    public function test_starting_twice_does_not_begin_again(): void
    {
        $source = new Numbers(250);
        $import = $this->saving($source, 250);
        $this->runner->step($import, $source);

        $this->assertSame(100, $this->runner->start($import)?->position);
    }

    public function test_a_chunk_that_cannot_be_saved_stops_the_import_and_keeps_earlier_chunks(): void
    {
        $source = new Numbers(250);
        $import = $this->saving($source, 250);
        $this->runner->step($import, $source);
        $source->invalid = [150];

        $state = $this->runner->step($import, $source);
        $this->assertSame(Phase::Failed, $state?->phase);
        $this->assertSame(['invalid: 150'], $state->errors);
        $this->assertSame(100, $state->position);
        $this->assertSame(['create' => 100], $state->counts);
        $this->assertFalse($state->isUnfinished());
    }

    public function test_a_stopped_chunk_that_another_request_has_saved_does_not_fail_the_import(): void
    {
        $import = $this->saving(new Numbers(250), 250);
        $store = $this->store;
        $source = new class implements ChunkedImport
        {
            public function check(int $offset, int $limit): array
            {
                return [];
            }

            public function save(int $offset, int $limit): array
            {
                throw new ImportStopped(['changed']);
            }
        };
        // The other request gets its turn between the rollback and the stop
        $racing = new RacingStore($store, function () use ($store, $import): void {
            (new Runner($store, 100))->step($import, new Numbers(250));
        });

        $state = (new Runner($racing, 100))->step($import, $source);
        $this->assertSame(Phase::Saving, $state?->phase);
        $this->assertSame(100, $state->position);
        $this->assertSame([], $state->errors);
    }

    public function test_fail_ends_a_running_import_only(): void
    {
        $import = $this->store->create('ann', 10);
        $this->assertSame(['gone'], $this->runner->fail($import, ['gone'])?->errors);

        $source = new Numbers(10);
        $saved = $this->saving($source, 10);
        $this->runner->step($saved, $source);
        $this->assertSame(Phase::Saved, $this->runner->fail($saved, ['gone'])?->phase);
    }

    public function test_a_deleted_import_is_null(): void
    {
        $import = $this->store->create('ann', 10);
        $this->store->delete($import);

        $this->assertNull($this->runner->step($import, new Numbers(10)));
        $this->assertNull($this->runner->start($import));
        $this->assertNull($this->runner->fail($import, []));
    }

    public function test_an_import_without_rows_ends_at_once(): void
    {
        $import = $this->store->create('ann', 0);
        $this->assertSame(Phase::Checked, $this->runner->step($import, new Numbers(0))?->phase);
        $this->runner->start($import);
        $this->assertSame(Phase::Saved, $this->runner->step($import, new Numbers(0))?->phase);
    }

    public function test_a_chunk_size_below_one_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Runner($this->store, 0);
    }

    private function saving(Numbers $source, int $total): State
    {
        $import = $this->store->create('ann', $total);
        while ($this->runner->step($import, $source)?->isRunning()) {
        }
        $this->runner->start($import);

        return $import;
    }

    /**
     * @return list<array{int, bool}>
     */
    private function steps(State $import, Numbers $source, int $times): array
    {
        $seen = [];
        for ($i = 0; $i < $times; $i++) {
            $progress = $this->runner->step($import, $source)?->progress();
            $seen[] = [$progress['position'], $progress['running']];
        }

        return $seen;
    }

    private function latest(State $import): State
    {
        return $this->store->find($import->id, $import->owner);
    }
}
