<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Template Driver
    |--------------------------------------------------------------------------
    |
    | The driver key used when hydrating raw ad-hoc strings without specifying
    | a driver explicitly.
    |
    */
    'default_driver' => env('TEMPLATES_DEFAULT_DRIVER', 'blade'),

    /*
    |--------------------------------------------------------------------------
    | Built-in Drivers
    |--------------------------------------------------------------------------
    |
    | Additional drivers (such as 'fillable_pdf' from saccharine/documents)
    | should be registered via TemplateDriverRegistry in a ServiceProvider.
    |
    */
    'drivers' => [
        'blade' => \Saccharine\Templates\Drivers\BladeTemplateDriver::class,
        'markdown' => \Saccharine\Templates\Drivers\MarkdownTemplateDriver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ambient Context Providers
    |--------------------------------------------------------------------------
    |
    | Optional namespace => provider class mappings evaluated lazily when
    | templates or batch runs request ambient context.
    |
    */
    'ambient_providers' => [],
];