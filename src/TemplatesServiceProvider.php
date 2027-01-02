<?php

namespace Saccharine\Templates;

use Illuminate\Support\ServiceProvider;
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\Support\TemplateAuthorizer;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplatesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/templates.php', 'templates');

        $this->app->singleton(TemplateDriverRegistry::class, function () {
            $registry = new TemplateDriverRegistry();

            foreach (config('templates.drivers', []) as $key => $driverClass) {
                $registry->register($key, $driverClass);
            }

            return $registry;
        });

        $this->app->singleton(AmbientContextRegistry::class, function () {
            $registry = new AmbientContextRegistry();

            foreach (config('templates.ambient_providers', []) as $namespace => $provider) {
                $registry->register((string) $namespace, $provider);
            }

            return $registry;
        });

        $this->app->singleton(TemplateAuthorizer::class, fn () => new TemplateAuthorizer());

        $this->app->singleton(TemplateEngine::class, function ($app) {
            return new TemplateEngine(
                $app->make(TemplateDriverRegistry::class),
                $app->make(AmbientContextRegistry::class),
                $app->make(TemplateAuthorizer::class),
            );
        });

        $this->app->singleton(TemplateVersionManager::class, function ($app) {
            return new TemplateVersionManager(
                $app->make(TemplateDriverRegistry::class),
                $app->make(TemplateAuthorizer::class),
            );
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->publishes([
            __DIR__ . '/../config/templates.php' => config_path('templates.php'),
        ], 'templates-config');
    }
}
