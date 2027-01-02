<?php

use Saccharine\Templates\Drivers\TwigTemplateDriver;
use Saccharine\Templates\Exceptions\TemplateValidationException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Support\TemplateDriverRegistry;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;
use Twig\Error\RuntimeError;

beforeEach(function () {
    app(TemplateDriverRegistry::class)->register('twig', TwigTemplateDriver::class);
});

it('renders dynamic Twig logic with loops, conditionals, allowed filters, and autoescaping', function () {
    $engine = app(TemplateEngine::class);

    $source = <<<'TWIG'
<h1>{{ client.name|upper }}</h1>
{% if items|length > 0 %}
<ul>
{% for item in items %}
<li>{{ item.label }}: ${{ item.price|number_format(2) }}</li>
{% endfor %}
</ul>
{% endif %}
TWIG;

    $rendered = $engine->renderRaw($source, [
        'client' => ['name' => 'Acme <Corp>'],
        'items' => [
            ['label' => 'Widget', 'price' => 12.5],
            ['label' => 'Gadget', 'price' => 30],
        ],
    ], driver: 'twig');

    expect($rendered)
        ->toContain('<h1>ACME &lt;CORP&gt;</h1>')
        ->toContain('<li>Widget: $12.50</li>')
        ->toContain('<li>Gadget: $30.00</li>');
});

it('enforces strict_variables on undefined variables at render time', function () {
    $engine = app(TemplateEngine::class);

    expect(fn () => $engine->renderRaw('Hello {{ missing_var }}', [], driver: 'twig'))
        ->toThrow(RuntimeError::class);
});

it('blocks syntax errors and disallowed sandbox tags, filters, and functions at publish time with line numbers', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Sandboxed Contract', 'key' => 'doc.twig']);

    // 1. Disallowed tag on line 2
    $badTagDraft = $manager->createDraft($template, [
        'driver' => 'twig',
        'content' => "Line 1\n{% include 'secret.twig' %}",
    ]);

    try {
        $manager->publish($badTagDraft);
        $this->fail('Expected TemplateValidationException for disallowed tag.');
    } catch (TemplateValidationException $e) {
        expect($e->errors)->toHaveCount(1)
            ->and($e->errors[0])->toContain('Line 2:')
            ->and($e->errors[0])->toContain('include');
    }

    // 2. Disallowed filter (|raw) on line 3
    $badFilterDraft = $manager->createDraft($template, [
        'driver' => 'twig',
        'content' => "Line 1\nLine 2\n{{ html|raw }}",
    ]);

    try {
        $manager->publish($badFilterDraft);
        $this->fail('Expected TemplateValidationException for disallowed filter.');
    } catch (TemplateValidationException $e) {
        expect($e->errors)->toHaveCount(1)
            ->and($e->errors[0])->toContain('Line 3:')
            ->and($e->errors[0])->toContain('raw');
    }

    // 3. Disallowed function (constant) on line 2
    $badFuncDraft = $manager->createDraft($template, [
        'driver' => 'twig',
        'content' => "Header\n{{ constant('PHP_VERSION') }}",
    ]);

    try {
        $manager->publish($badFuncDraft);
        $this->fail('Expected TemplateValidationException for disallowed function.');
    } catch (TemplateValidationException $e) {
        expect($e->errors)->toHaveCount(1)
            ->and($e->errors[0])->toContain('Line 2:')
            ->and($e->errors[0])->toContain('constant');
    }

    // 4. Syntax error on line 2
    $syntaxDraft = $manager->createDraft($template, [
        'driver' => 'twig',
        'content' => "Header\n{% if open %}",
    ]);

    try {
        $manager->publish($syntaxDraft);
        $this->fail('Expected TemplateValidationException for syntax error.');
    } catch (TemplateValidationException $e) {
        expect($e->errors)->toHaveCount(1)
            ->and($e->errors[0])->toContain('Line 2:');
    }

    // 5. Valid Twig template publishes cleanly
    $validDraft = $manager->createDraft($template, [
        'driver' => 'twig',
        'content' => "Hello {{ client.name|title }}!\n{% for n in range(1, 3) %}{{ n }}{% endfor %}",
    ]);

    $published = $manager->publish($validDraft);
    expect($published->isPublished())->toBeTrue();
});
