<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel\Tests;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Otaqq\ChunkedImport\Phase;
use Otaqq\ChunkedImport\Runner;
use Otaqq\ChunkedImport\State;
use Otaqq\ChunkedImport\Store;
use RuntimeException;

final class CacheTableStoreTest extends TestCase
{
    public function test_keeps_everything_about_an_import(): void
    {
        $import = $this->store()->create('ann', 3, ['encoding' => 'sjis', 'options' => ['a' => 1]]);
        $import->phase = Phase::Saving;
        $import->position = 2;
        $import->counts = ['create' => 2];
        $import->errors = ['名前は必須です。'];
        $this->store()->put($import);

        $this->assertEquals($import, $this->store()->find($import->id, 'ann'));
        $this->assertEquals($import, $this->store()->find(strtoupper($import->id), 'ann'));
    }

    public function test_finds_only_the_owners_imports(): void
    {
        $first = $this->store()->create(1, 1);
        $second = $this->store()->create(1, 1);
        $other = $this->store()->create(12, 1);

        $this->assertNull($this->store()->find($first->id, 12));
        $this->assertNull($this->store()->find('%', 1));
        $this->assertSame([$first->id, $second->id], array_column($this->store()->of(1), 'id'));
        $this->assertSame([$other->id], array_column($this->store()->of('12'), 'id'));

        $this->store()->delete($first);
        $this->assertNull($this->store()->find($first->id, 1));
        $this->assertSame([$second->id], array_column($this->store()->of(1), 'id'));
    }

    public function test_expired_imports_are_gone_and_removed_from_the_table_by_the_next_one(): void
    {
        $old = $this->store()->create('ann', 1);
        cache()->store('database')->put('unrelated', 1, 60);
        $this->travel(23)->hours();
        $this->store()->put($old);
        $this->travel(23)->hours();
        $this->assertNotNull($this->store()->find($old->id, 'ann'), 'the lifetime counts from the last chunk');

        $this->travel(2)->hours();
        $this->store()->create('bob', 1);
        $this->assertSame(2, DB::table('cache')->count(), 'the new import and the unrelated row');
        $this->assertNull($this->store()->find($old->id, 'ann'));
    }

    public function test_saves_rows_and_position_together(): void
    {
        $source = new People(['a', 'b', 'c']);
        $import = $this->saving($source, 3);

        $this->assertSame(2, $this->runner()->step($import, $source)?->position);
        $this->assertSame(Phase::Saved, $this->runner()->step($import, $source)?->phase);
        $this->runner()->step($import, $source);
        $this->assertSame(['a', 'b', 'c'], $this->names());
    }

    public function test_a_stopped_chunk_leaves_no_rows(): void
    {
        $source = new People(['a', 'b', 'c', 'stop']);
        $import = $this->saving($source, 4);
        $this->runner()->step($import, $source);

        $state = $this->runner()->step($import, $source);
        $this->assertSame([Phase::Failed, 2, ['stopped']], [$state?->phase, $state?->position, $state?->errors]);
        $this->assertSame(['a', 'b'], $this->names());
    }

    public function test_a_crash_leaves_no_rows_and_the_chunk_can_be_tried_again(): void
    {
        $import = $this->saving(new People(['a', 'b', 'c', 'd']), 4);
        $this->runner()->step($import, new People(['a', 'b', 'c', 'd']));
        try {
            $this->runner()->step($import, new People(['a', 'b', 'c', 'crash']));
            $this->fail('the exception must reach the caller');
        } catch (RuntimeException $e) {
            $this->assertSame('crashed', $e->getMessage());
        }
        $this->assertSame(['a', 'b'], $this->names());

        $this->assertSame(Phase::Saved, $this->runner()->step($import, new People(['a', 'b', 'c', 'd']))?->phase);
        $this->assertSame(['a', 'b', 'c', 'd'], $this->names());
    }

    public function test_another_request_for_the_same_import_waits(): void
    {
        $import = $this->store()->create('ann', 1);
        config(['chunked-import.store' => 'other']);
        $other = $this->store();
        config(['chunked-import.store' => 'database']);
        match (DB::getDriverName()) {
            'mysql' => DB::connection('other')->statement('set innodb_lock_wait_timeout = 1'),
            'pgsql' => DB::connection('other')->statement("set lock_timeout = '200ms'"),
            default => null,
        };

        $this->store()->locked($import, function (State $state) use ($other): void {
            try {
                $other->locked($state, fn () => $this->fail('the second request must wait'));
                $this->fail('the second request must time out');
            } catch (QueryException $e) {
                $this->assertMatchesRegularExpression('/lock/i', $e->getMessage());
            }
            $state->position = 1;
            $this->store()->put($state);
        });

        $this->assertSame(1, $other->locked($import, fn (State $state) => $state->position), 'and then sees the latest state');
    }

    public function test_a_store_without_a_table_is_refused(): void
    {
        config(['chunked-import.store' => 'array']);
        $this->expectException(LogicException::class);
        $this->store();
    }

    private function store(): Store
    {
        return $this->app->make(Store::class);
    }

    private function runner(): Runner
    {
        return $this->app->make(Runner::class);
    }

    private function saving(People $source, int $total): State
    {
        $import = $this->store()->create('ann', $total);
        while ($this->runner()->step($import, $source)?->isRunning()) {
        }
        $this->runner()->start($import);

        return $import;
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return DB::table('people')->orderBy('id')->pluck('name')->all();
    }
}
