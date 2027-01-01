<?php

use Saccharine\Templates\Contracts\AmbientContextProviderInterface;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\TemplateEngine;

it('lazily injects ambient slots requested by version metadata without overriding explicit data', function () {
    $calls = 0;

    $provider = new class($calls) implements AmbientContextProviderInterface {
        public function __construct(public int &$calls) {}

        public function namespace(): string
        {
            return 'system';
        }

        public function resolve(array $input = []): mixed
        {
            $this->calls++;

            return ['env' => 'default-env', 'timezone' => 'America/Toronto'];
        }
    };

    app(AmbientContextRegistry::class)->register('system', $provider);

    $template = Template::create(['name' => 'Notice', 'key' => 'doc.notice', 'is_active' => true]);
    $template->versions()->create([
        'version_number' => 1,
        'status' => 'published',
        'driver' => 'blade',
        'meta' => ['ambient_slots' => ['system']],
        'content' => '{{ $system["timezone"] }} | {{ $system["env"] }}',
    ]);

    $output = app(TemplateEngine::class)->renderByKey('doc.notice', input: [
        'system' => ['env' => 'override-env'],
    ]);

    expect($output)->toBe('America/Toronto | override-env')
        ->and($calls)->toBe(1);
});

it('skips ambient providers that are not requested by the template', function () {
    $calls = 0;

    app(AmbientContextRegistry::class)->register('expensive', function () use (&$calls) {
        $calls++;

        return ['value' => 'never-needed'];
    });

    $output = app(TemplateEngine::class)->renderRaw('Hello {{ $name }}', ['name' => 'World']);

    expect($output)->toBe('Hello World')
        ->and($calls)->toBe(0);
});

it('memoizes ambient providers across renderMany batches', function () {
    $calls = 0;

    app(AmbientContextRegistry::class)->register('org', function () use (&$calls) {
        $calls++;

        return ['name' => 'Saccharine'];
    });

    foreach (['batch.one', 'batch.two'] as $key) {
        $template = Template::create(['name' => $key, 'key' => $key, 'is_active' => true]);
        $template->versions()->create([
            'version_number' => 1,
            'status' => 'published',
            'driver' => 'blade',
            'meta' => ['ambient_slots' => ['org']],
            'content' => '{{ $org["name"] }}:' . $key,
        ]);
    }

    $results = app(TemplateEngine::class)->renderMany(['batch.one', 'batch.two']);

    expect($results)->toBe([
        'batch.one' => 'Saccharine:batch.one',
        'batch.two' => 'Saccharine:batch.two',
    ])->and($calls)->toBe(1);
});