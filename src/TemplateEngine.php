<?php

namespace Saccharine\Templates;

use DateTimeInterface;
use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Exceptions\InvalidContextResolverException;
use Saccharine\Templates\Exceptions\NoActiveVersionException;
use Saccharine\Templates\Exceptions\TemplateNotFoundException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateEngine
{
    public function __construct(
        protected TemplateDriverRegistry $registry,
        protected ?AmbientContextRegistry $ambientRegistry = null,
    ) {
        $this->ambientRegistry ??= app(AmbientContextRegistry::class);
    }

    /**
     * Look up a template by its machine key, resolve its effective version
     * (or an explicit draft/historical version ID), and render it.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>|null  $ambientSlots
     */
    public function renderByKey(
        string $key,
        ?TemplateContext $context = null,
        array $input = [],
        ?DateTimeInterface $asOf = null,
        ?string $versionId = null,
        ?array $ambientSlots = null,
    ): string {
        $version = $this->resolveVersionByKey($key, $asOf, $versionId);

        return $this->renderVersion($version, $context, $input, $ambientSlots);
    }

    /**
     * Hydrate multiple templates in a single run, memoizing context resolvers
     * so shared data is only queried once per batch.
     *
     * @param  array<int, string>  $keys
     * @param  array<string, mixed>  $input
     * @param  array<int, string>|null  $ambientSlots
     * @return array<string, string>
     */
    public function renderMany(
        array $keys,
        ?TemplateContext $sharedContext = null,
        array $input = [],
        ?DateTimeInterface $asOf = null,
        ?array $ambientSlots = null,
    ): array {
        $results = [];
        $resolverCache = [];
        $ambientCache = [];

        foreach ($keys as $key) {
            $version = $this->resolveVersionByKey($key, $asOf);
            $context = $this->resolveContextForBatch(
                $version,
                $sharedContext,
                $input,
                $resolverCache,
                $ambientSlots,
                $ambientCache,
            );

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
     * @param  array<int, string>|null  $ambientSlots
     */
    public function renderVersion(
        TemplateVersion $version,
        ?TemplateContext $context = null,
        array $input = [],
        ?array $ambientSlots = null,
    ): string {
        $resolved = $context ?? $this->resolveContext($version, $input);
        $slots = $ambientSlots ?? $this->versionAmbientSlots($version);

        if ($slots !== []) {
            $ambient = $this->ambientRegistry->resolveContext($slots, $input);
            $resolved = $ambient->merge($resolved);
        }

        return $this->registry
            ->get($version->driver)
            ->render($version, $resolved);
    }

    /**
     * Hydrate an ad-hoc string or asset without a database record.
     *
     * @param  TemplateContext|array<string, mixed>  $context
     * @param  array<int, string>  $ambientSlots
     */
    public function renderRaw(
        string $source,
        TemplateContext|array $context = [],
        ?string $driver = null,
        array $ambientSlots = [],
    ): string {
        $driver ??= (string) config('templates.default_driver', 'blade');
        $resolvedContext = $context instanceof TemplateContext
            ? $context
            : $this->arrayToContext($context);

        if ($ambientSlots !== []) {
            $ambient = $this->ambientRegistry->resolveContext($ambientSlots, $resolvedContext->toArray());
            $resolvedContext = $ambient->merge($resolvedContext);
        }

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
     * @return array<int, string>
     */
    protected function versionAmbientSlots(TemplateVersion $version): array
    {
        $slots = $version->meta['ambient_slots'] ?? [];

        return is_array($slots) ? array_values($slots) : [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, TemplateContext>  $resolverCache
     * @param  array<int, string>|null  $ambientSlots
     * @param  array<string, mixed>  $ambientCache
     */
    protected function resolveContextForBatch(
        TemplateVersion $version,
        ?TemplateContext $sharedContext,
        array $input,
        array &$resolverCache,
        ?array $ambientSlots,
        array &$ambientCache,
    ): TemplateContext {
        $resolverClass = $version->resolver_class;

        if (! $resolverClass) {
            $base = $sharedContext ?? $this->arrayToContext($input);
        } else {
            $cacheKey = $resolverClass . ':' . md5(json_encode($input));

            if (! isset($resolverCache[$cacheKey])) {
                $resolverCache[$cacheKey] = $this->resolveContext($version, $input);
            }

            $base = $sharedContext
                ? $sharedContext->merge($resolverCache[$cacheKey])
                : $resolverCache[$cacheKey];
        }

        $slots = $ambientSlots ?? $this->versionAmbientSlots($version);

        if ($slots === []) {
            return $base;
        }

        $ambient = new TemplateContext();

        foreach ($slots as $namespace) {
            if (! $this->ambientRegistry->has($namespace)) {
                continue;
            }

            $ambientKey = $namespace . ':' . md5(json_encode($input));

            if (! array_key_exists($ambientKey, $ambientCache)) {
                $ambientCache[$ambientKey] = $this->ambientRegistry->resolveNamespace($namespace, $input);
            }

            $ambient->add($namespace, $ambientCache[$ambientKey]);
        }

        return $ambient->merge($base);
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