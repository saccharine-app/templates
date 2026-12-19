<?php

namespace Saccharine\Templates;

use DateTimeInterface;
use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Exceptions\InvalidContextResolverException;
use Saccharine\Templates\Exceptions\NoActiveVersionException;
use Saccharine\Templates\Exceptions\TemplateNotFoundException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateEngine
{
    public function __construct(
        protected TemplateDriverRegistry $registry,
    ) {}

    /**
     * Look up a template by its machine key, resolve its effective version
     * (or an explicit draft/historical version ID), and render it.
     *
     * @param  array<string, mixed>  $input
     */
    public function renderByKey(
        string $key,
        ?TemplateContext $context = null,
        array $input = [],
        ?DateTimeInterface $asOf = null,
        ?string $versionId = null,
    ): string {
        $version = $this->resolveVersionByKey($key, $asOf, $versionId);

        return $this->renderVersion($version, $context, $input);
    }

    /**
     * Hydrate multiple templates in a single run, memoizing context resolvers
     * so shared data is only queried once per batch.
     *
     * @param  array<int, string>  $keys
     * @param  array<string, mixed>  $input
     * @return array<string, string>  Map of template key => hydrated output
     */
    public function renderMany(
        array $keys,
        ?TemplateContext $sharedContext = null,
        array $input = [],
        ?DateTimeInterface $asOf = null,
    ): array {
        $results = [];
        $resolverCache = [];

        foreach ($keys as $key) {
            $version = $this->resolveVersionByKey($key, $asOf);
            $context = $this->resolveContextForBatch($version, $sharedContext, $input, $resolverCache);

            $results[$key] = $this->registry
                ->get($version->driver)
                ->render($version, $context);
        }

        return $results;
    }

    /**
     * Render a stored TemplateVersion using its configured driver.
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

    protected function resolveVersionByKey(
        string $key,
        ?DateTimeInterface $asOf = null,
        ?string $versionId = null,
    ): TemplateVersion {
        $template = Template::where('key', $key)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            throw TemplateNotFoundException::forKey($key);
        }

        if ($versionId !== null) {
            $version = $template->versions()->find($versionId);

            if (! $version) {
                throw NoActiveVersionException::forVersionId($key, $versionId);
            }

            return $version;
        }

        $version = $template->activeVersion($asOf);

        if (! $version) {
            throw NoActiveVersionException::forTemplate($key, $asOf);
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, TemplateContext>  $resolverCache
     */
    protected function resolveContextForBatch(
        TemplateVersion $version,
        ?TemplateContext $sharedContext,
        array $input,
        array &$resolverCache,
    ): TemplateContext {
        $resolverClass = $version->resolver_class;

        if (! $resolverClass) {
            return $sharedContext ?? $this->arrayToContext($input);
        }

        $cacheKey = $resolverClass . ':' . md5(json_encode($input));

        if (! isset($resolverCache[$cacheKey])) {
            $resolverCache[$cacheKey] = $this->resolveContext($version, $input);
        }

        return $sharedContext
            ? $sharedContext->merge($resolverCache[$cacheKey])
            : $resolverCache[$cacheKey];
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
            throw InvalidContextResolverException::forClass($resolverClass);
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