<?php

use Illuminate\Support\Facades\Event;
use Saccharine\Templates\Contracts\DocumentedContextResolverInterface;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Events\TemplateVersionPublished;
use Saccharine\Templates\Exceptions\TemplateValidationException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;
use Saccharine\Templates\TemplateVersionManager;

it('blocks publishing when a validatable driver reports errors', function () {
    Event::fake([TemplateVersionPublished::class]);

    $driver = new class implements TemplateDriverInterface, ValidatableDriverInterface {
        public function key(): string
        {
            return 'strict_test';
        }

        public function label(): string
        {
            return 'Strict Test Driver';
        }

        public function isTextBased(): bool
        {
            return true;
        }

        public function render(TemplateVersion $version, TemplateContext $context): string
        {
            return (string) $version->content;
        }

        public function renderRaw(string $source, TemplateContext $context): string
        {
            return $source;
        }

        public function validate(TemplateVersion $version): array
        {
            return str_contains((string) $version->content, 'INVALID')
                ? ['Forbidden token [INVALID] found in template content.']
                : [];
        }
    };

    app(TemplateDriverRegistry::class)->register('strict_test', $driver);

    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Strict Notice', 'key' => 'doc.strict']);

    $badDraft = $manager->createDraft($template, [
        'driver' => 'strict_test',
        'content' => 'This contains INVALID syntax.',
    ]);

    expect(fn () => $manager->publish($badDraft))
        ->toThrow(TemplateValidationException::class, 'Forbidden token [INVALID]');

    expect($badDraft->fresh()->isDraft())->toBeTrue();
    Event::assertNotDispatched(TemplateVersionPublished::class);

    $goodDraft = $manager->createDraft($template, [
        'driver' => 'strict_test',
        'content' => 'This is clean.',
    ]);

    $published = $manager->publish($goodDraft);

    expect($published->isPublished())->toBeTrue();
    Event::assertDispatchedTimes(TemplateVersionPublished::class, 1);
});

it('exposes documented variables and sample input from documented context resolvers', function () {
    $resolver = new class implements DocumentedContextResolverInterface {
        public function resolve(array $input): TemplateContext
        {
            return (new TemplateContext())
                ->add('order', ['reference' => 'ORD-' . $input['order_id']]);
        }

        public function availableVariables(): array
        {
            return [
                'order.reference' => 'Unique order reference number',
            ];
        }

        public function sampleInput(): array
        {
            return ['order_id' => 1042];
        }
    };

    $context = $resolver->resolve($resolver->sampleInput());

    expect($resolver->availableVariables())->toBe([
        'order.reference' => 'Unique order reference number',
    ])->and($context->toFlatArray())->toBe([
        'order.reference' => 'ORD-1042',
    ]);
});