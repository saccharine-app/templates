<?php

namespace Saccharine\Templates;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Events\TemplateRendered;
use Saccharine\Templates\Exceptions\InvalidContextResolverException;
use Saccharine\Templates\Exceptions\NoActiveVersionException;
use Saccharine\Templates\Exceptions\TemplateNotFoundException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\Support\TemplateAuthorizer;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateEngine
{
    public function __construct(
        protected TemplateDriverRegistry $registry,
        protected ?AmbientContextRegistry $ambientRegistry = null,
        protected ?TemplateAuthorizer $authorizer = null,
    ) {
        $this->ambientRegistry ??= app(AmbientContextRegistry::class);
        $this->authorizer ??= app(TemplateAuthorizer::class);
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
        ?Authenticatable $actor = null,
    ): string {
        $this->authorizer->authorizeHistoricalRender($asOf, $actor);

        $version = $this->resolveVersionByKey($key, $asOf, $versionId);

        return $this->renderVersionInternal($version, $context, $input, $ambientSlots, $key);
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
        ?Authenticatable $actor = null,
    ): array {
        $this->authorizer->authorizeHistoricalRender($asOf, $actor);

        $results = [];
        $resolverCache = [];
        $ambientCache = [];

        foreach ($keys as $key) {
            $version = $this->resolveVersionByKey($key, $asOf);
            $slots = $ambientSlots ?? $this->versionAmbientSlots($version);
            $context = $this->resolveContextForBatch(
                $version,
                $sharedContext,
                $input,
                $resolverCache,
                $slots,
                $ambientCache,
            );

            $results[$key] = $this->executeDriver(
                driver: $version->driver,
                render: fn (): string => $this->registry->get($version->driver)->render($version, $context),
                version: $version,
                templateKey: $key,
                ambientSlots: $slots,
            );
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
        $templateKey = $version->relationLoaded('template')
            ? $version->template?->key
            : $version->template()->value('key');

        return $this->renderVersionInternal($version, $context, $input, $ambientSlots, $templateKey);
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

        return $this->executeDriver(
            driver: $driver,
            render: fn (): string => $this->registry->get($driver)->renderRaw($source, $resolvedContext),
            version: null,
            templateKey: null,
            ambientSlots: array_values($ambientSlots),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, string>|null  $ambientSlots
     */
    protected function renderVersionInternal(
        TemplateVersion $version,
        ?TemplateContext $context,
        array $input,
        ?array $ambientSlots,
        ?string $templateKey,
    ): string {
        $resolved = $context ?? $this->resolveContext($version, $input);
        $slots = $ambientSlots ?? $this->versionAmbientSlots($version);

        if ($slots !== []) {
            $ambient = $this->ambientRegistry->resolveContext($slots, $input);
            $resolved = $ambient->merge($resolved);
        }

        return $this->executeDriver(
            driver: $version->driver,
            render: fn (): string => $this->registry->get($version->driver)->render($version, $resolved),
            version: $version,
            templateKey: $templateKey,
            ambientSlots: $slots,
        );
    }

    /**
     * @param  callable(): string  $render
     * @param  array<int, string>  $ambientSlots
     */
    protected function executeDriver(
        string $driver,
        callable $render,
        ?TemplateVersion $version,
        ?string $templateKey,
        array $ambientSlots,
    ): string {
        $startedAt = hrtime(true);
        $output = $render();
        $durationMs = round((hrtime(true) - $startedAt) / 1_000_000, 3);

        if (config('templates.events.dispatch_rendered', true)) {
            TemplateRendered::dispatch(
                $driver,
                $version,
                $templateKey,
                $durationMs,
                strlen($output),
                $ambientSlots,
            );
        }

        return $output;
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
     * @param  array<int, string>  $slots
     * @param  array<string, mixed>  $ambientCache
     */
    protected function resolveContextForBatch(
        TemplateVersion $version,
        ?TemplateContext $sharedContext,
        array $input,
        array &$resolverCache,
        array $slots,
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
