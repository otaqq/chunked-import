<?php

declare(strict_types=1);

namespace Otaqq\ChunkedImport\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Otaqq\ChunkedImport\Runner;
use Otaqq\ChunkedImport\Store;

/**
 * Binds Store and Runner, and registers the config, the <x-chunked-import::progress> component and its texts.
 */
final class ChunkedImportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/chunked-import.php', 'chunked-import');

        $this->app->bind(Store::class, function (Application $app): Store {
            $config = $app['config'];
            $name = (string) $config->get('chunked-import.store');

            return new CacheTableStore(
                $app['cache']->store($name),
                (string) $config->get("cache.stores.{$name}.table", 'cache'),
                (int) $config->get('chunked-import.lifetime_hours') * 3600,
            );
        });
        $this->app->bind(Runner::class, fn (Application $app) => new Runner($app->make(Store::class), (int) $app['config']->get('chunked-import.chunk')));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chunked-import');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'chunked-import');

        $this->publishes([__DIR__.'/../config/chunked-import.php' => config_path('chunked-import.php')], 'chunked-import-config');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/chunked-import')], 'chunked-import-views');
        $this->publishes([__DIR__.'/../resources/lang' => $this->app->langPath('vendor/chunked-import')], 'chunked-import-lang');
    }

    /**
     * The browser part, for the script component.
     */
    public static function script(): string
    {
        return (string) file_get_contents(__DIR__.'/../../../js/src/progress.js');
    }
}
