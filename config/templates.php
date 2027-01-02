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
    | Additional opt-in drivers (such as 'twig', 'docx', 'xlsx', or
    | 'fillable_pdf' from saccharine/documents) can be added here or registered
    | via TemplateDriverRegistry in a ServiceProvider.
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

    /*
    |--------------------------------------------------------------------------
    | Domain Events
    |--------------------------------------------------------------------------
    |
    | Control optional event dispatching. Disable dispatch_rendered in
    | ultra-high-throughput render loops if you do not consume TemplateRendered.
    |
    */
    'events' => [
        'dispatch_rendered' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Safe Drafts & Permission Gates
    |--------------------------------------------------------------------------
    |
    | Authorization enforcement is opt-in (enforce => false) so headless queue
    | workers, CLI commands, and BPMN tasks continue working without a user.
    | When enabled, Laravel Gate abilities restrict code-executing drivers,
    | lifecycle transitions, historical lookups, and optional dual approval.
    |
    */
    'permissions' => [
        'enforce' => false,
        'code_drivers' => ['blade', 'markdown'],
        'require_dual_approval' => false,
        'abilities' => [
            'manage_code_templates' => 'templates.manage-code',
            'publish' => 'templates.publish',
            'archive' => 'templates.archive',
            'rollback' => 'templates.rollback',
            'render_historical' => 'templates.render-historical',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sandboxed Twig Driver Policy
    |--------------------------------------------------------------------------
    |
    | Used when \Saccharine\Templates\Drivers\TwigTemplateDriver is registered.
    | Requires `composer require twig/twig`.
    |
    */
    'twig' => [
        'strict_variables' => true,
        'autoescape' => 'html',
        'allowed_tags' => ['if', 'for', 'set', 'verbatim'],
        'allowed_filters' => [
            'escape',
            'upper',
            'lower',
            'title',
            'capitalize',
            'trim',
            'nl2br',
            'date',
            'number_format',
            'round',
            'abs',
            'default',
            'first',
            'last',
            'length',
            'join',
            'slice',
            'replace',
            'split',
            'striptags',
            'url_encode',
        ],
        'allowed_functions' => ['range', 'min', 'max', 'cycle'],
        'allowed_methods' => [],
        'allowed_properties' => [],
    ],
];
