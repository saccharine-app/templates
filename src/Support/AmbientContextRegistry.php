<?php

namespace Saccharine\Templates\Support;

use Closure;
use Saccharine\Templates\Contracts\AmbientContextProviderInterface;

class AmbientContextRegistry
{
    /** @var array<string, AmbientContextProviderInterface|class-string<AmbientContextProviderInterface>|Closure(array):mixed> */
    protected array $providers = [];

    /**
     * Register an ambient provider instance, class string, or lazy closure.
     *
     * @param  AmbientContextProviderInterface|class-string<AmbientContextProviderInterface>|Closure(array<string, mixed>):mixed  $provider
     */
    public function register(
        string $namespace,
        AmbientContextProviderInterface|string|Closure $provider,
    ): self {
        $this->providers[$namespace] = $provider;

        return $this;
    }

    public function has(string $namespace): bool
    {
        return isset($this->providers[$namespace]);
    }

    /**
     * @return array<int, string>
     */
    public function namespaces(): array
    {
        return array_keys($this->providers);
    }

    /**
     * Resolve a single ambient slot on demand.
     *
     * @param  array<string, mixed>  $input
     */
    public function resolveNamespace(string $namespace, array $input = []): mixed
    {
        $provider = $this->providers[$namespace] ?? null;

        if ($provider === null) {
            return null;
        }

        if ($provider instanceof Closure) {
            return $provider($input);
        }

        if (is_string($provider)) {
            $provider = app($provider);
            $this->providers[$namespace] = $provider;
        }

        return $provider->resolve($input);
    }

    /**
     * Build a TemplateContext containing only the requested namespaces
     * (or all registered namespaces if $namespaces is null).
     *
     * @param  array<int, string>|null  $namespaces
     * @param  array<string, mixed>  $input
     */
    public function resolveContext(?array $namespaces = null, array $input = []): TemplateContext
    {
        $context = new TemplateContext();
        $targets = $namespaces ?? $this->namespaces();

        foreach ($targets as $namespace) {
            if (! $this->has($namespace)) {
                continue;
            }

            $context->add($namespace, $this->resolveNamespace($namespace, $input));
        }

        return $context;
    }
}