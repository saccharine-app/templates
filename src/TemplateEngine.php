<?php

namespace Saccharine\Templates;

use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateEngine
{
    public function __construct(
        protected TemplateDriverRegistry $registry,
    ) {}

    /**
     * Render a stored TemplateVersion using its configured driver.
     * If no context is passed and the version defines a resolver_class,
     * the resolver is instantiated via the container using $input.
     *
     * @param  array<string, mixed>  $input
     */
    public function renderVersion(
        TemplateVersion $version,
        ?TemplateContext $context = null,
        array $input = [],
    ): string {
        $context ??= $this->resolveContext($version, $input);

        return $this->registry
            ->get($version->driver)
            ->render($version, $context);
    }

    /**
     * Hydrate an ad-hoc string or asset without a database record.
     *
     * @param  TemplateContext|array<string, mixed>  $context
     */
    public function renderRaw(
        string $source,
        TemplateContext|array $context = [],
        ?string $driver = null,
    ): string {
        $driver ??= (string) config('templates.default_driver', 'blade');
        $resolvedContext = $context instanceof TemplateContext
            ? $context
            : $this->arrayToContext($context);

        return $this->registry
            ->get($driver)
            ->renderRaw($source, $resolvedContext);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function resolveContext(TemplateVersion $version, array $input): TemplateContext
    {
        $resolverClass = $version->resolver_class;

        if (! $resolverClass) {
            return $this->arrayToContext($input);
        }

        $resolver = app($resolverClass);

        if (! $resolver instanceof ContextResolverInterface) {
            throw new \InvalidArgumentException(
                "Resolver [{$resolverClass}] must implement " . ContextResolverInterface::class
            );
        }

        return $resolver->resolve($input);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function arrayToContext(array $data): TemplateContext
    {
        $context = new TemplateContext();

        foreach ($data as $key => $value) {
            $context->add((string) $key, $value);
        }

        return $context;
    }
}