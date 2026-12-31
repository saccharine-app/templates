<?php

namespace Saccharine\Templates;

use Illuminate\Support\ServiceProvider;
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

        $this->app->singleton(TemplateEngine::class, function ($app) {
            return new TemplateEngine($app->make(TemplateDriverRegistry::class));
        });

        $this->app->singleton(TemplateVersionManager::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->publishes([
            __DIR__ . '/../config/templates.php' => config_path('templates.php'),
        ], 'templates-config');
    }
}