<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Testbench;
use Otaqq\ChunkedImport\Laravel\ChunkedImportServiceProvider;

abstract class TestCase extends Testbench
{
    private ?string $file = null;

    protected function getPackageProviders($app): array
    {
        return [ChunkedImportServiceProvider::class];
    }

    /**
     * SQLite by default; CHUNKED_IMPORT_DB=mysql or pgsql (with _DB_HOST, _USER, _PASSWORD) runs on that database.
     * "other" is a second connection to the same database, for a request at the same time; it does not wait long for locks.
     */
    protected function defineEnvironment($app): void
    {
        $driver = getenv('CHUNKED_IMPORT_DB') ?: 'sqlite';
        if ($driver === 'sqlite') {
            $this->file = (string) tempnam(sys_get_temp_dir(), 'chunked-import-');
        }
        $connection = match ($driver) {
            'sqlite' => ['driver' => 'sqlite', 'database' => $this->file, 'busy_timeout' => 100],
            default => [
                'driver' => $driver,
                'host' => getenv('CHUNKED_IMPORT_DB_HOST') ?: '127.0.0.1',
                'database' => 'chunked_import',
                'username' => getenv('CHUNKED_IMPORT_USER') ?: 'root',
                'password' => getenv('CHUNKED_IMPORT_PASSWORD') ?: '',
                'charset' => $driver === 'mysql' ? 'utf8mb4' : 'utf8',
                'collation' => $driver === 'mysql' ? 'utf8mb4_unicode_ci' : null,
            ],
        };
        $app['config']->set([
            'database.default' => 'main',
            'database.connections.main' => $connection,
            'database.connections.other' => $connection,
            // The prefix has characters that are wildcards in LIKE
            'cache.prefix' => 'my_app%',
            'cache.stores.database' => ['driver' => 'database', 'connection' => null, 'table' => 'cache'],
            'cache.stores.other' => ['driver' => 'database', 'connection' => 'other', 'table' => 'cache'],
            'chunked-import.chunk' => 2,
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::dropAllTables();
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->file) {
            unlink($this->file);
        }
    }
}
