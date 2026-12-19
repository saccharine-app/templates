<?php

use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Exceptions\NoActiveVersionException;
use Saccharine\Templates\Exceptions\TemplateNotFoundException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\TemplateEngine;

it('renders the active version of a template by key', function () {
    $template = Template::create(['name' => 'Welcome Email', 'key' => 'email.welcome', 'is_active' => true]);
    $template->versions()->create([
        'version_number' => 1,
        'status' => 'published',
        'driver' => 'blade',
        'content' => 'Hello {{ $name }}',
    ]);

    $output = app(TemplateEngine::class)->renderByKey('email.welcome', input: ['name' => 'Jane']);

    expect($output)->toBe('Hello Jane');
});

it('renders a specific draft version when versionId is provided', function () {
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract', 'is_active' => true]);
    $template->versions()->create([
        'version_number' => 1,
        'status' => 'published',
        'driver' => 'blade',
        'content' => 'Published v1',
    ]);
    $draft = $template->versions()->create([
        'version_number' => 2,
        'status' => 'draft',
        'driver' => 'blade',
        'content' => 'Draft v2 for {{ $client }}',
    ]);

    $output = app(TemplateEngine::class)->renderByKey(
        'doc.contract',
        input: ['client' => 'Acme'],
        versionId: $draft->id,
    );

    expect($output)->toBe('Draft v2 for Acme');
});

it('throws typed exceptions when template or active version is missing', function () {
    $engine = app(TemplateEngine::class);

    expect(fn () => $engine->renderByKey('missing.key'))
        ->toThrow(TemplateNotFoundException::class);

    $template = Template::create(['name' => 'Draft Only', 'key' => 'doc.draft', 'is_active' => true]);
    $template->versions()->create([
        'version_number' => 1,
        'status' => 'draft',
        'driver' => 'blade',
        'content' => 'Not live yet',
    ]);

    expect(fn () => $engine->renderByKey('doc.draft'))
        ->toThrow(NoActiveVersionException::class);
});

it('memoizes shared context resolvers across renderMany calls', function () {
    $resolver = new class implements ContextResolverInterface {
        public int $calls = 0;

        public function resolve(array $input): TemplateContext
        {
            $this->calls++;

            return (new TemplateContext())->add('order', ['id' => $input['order_id']]);
        }
    };

    app()->instance($resolver::class, $resolver);

    foreach (['packet.email', 'packet.invoice'] as $key) {
        $template = Template::create(['name' => $key, 'key' => $key, 'is_active' => true]);
        $template->versions()->create([
            'version_number' => 1,
            'status' => 'published',
            'driver' => 'blade',
            'resolver_class' => $resolver::class,
            'content' => $key . ': #{{ $order["id"] }}',
        ]);
    }

    $results = app(TemplateEngine::class)->renderMany(
        ['packet.email', 'packet.invoice'],
        input: ['order_id' => 42],
    );

    expect($results)->toBe([
        'packet.email' => 'packet.email: #42',
        'packet.invoice' => 'packet.invoice: #42',
    ])->and($resolver->calls)->toBe(1);
});