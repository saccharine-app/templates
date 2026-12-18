<?php

use Saccharine\Templates\TemplateEngine;

it('hydrates raw blade strings', function () {
    $engine = app(TemplateEngine::class);

    $output = $engine->renderRaw(
        '<h1>Hello {{ $client["name"] }}</h1>',
        ['client' => ['name' => 'Wayne Enterprises']],
        'blade'
    );

    expect($output)->toBe('<h1>Hello Wayne Enterprises</h1>');
});

it('hydrates raw markdown strings with blade variables', function () {
    $engine = app(TemplateEngine::class);

    $output = $engine->renderRaw(
        "# Contract\n\nClient: {{ \$client['name'] }}",
        ['client' => ['name' => 'Acme Corp']],
        'markdown'
    );

    expect($output)->toBe("<h1>Contract</h1>\n<p>Client: Acme Corp</p>\n");
});