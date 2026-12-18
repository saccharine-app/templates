<?php

namespace Saccharine\Templates\Support;

use InvalidArgumentException;
use Saccharine\Templates\Contracts\TemplateDriverInterface;

class TemplateDriverRegistry
{
    /** @var array<string, TemplateDriverInterface|class-string<TemplateDriverInterface>> */
    protected array $drivers = [];

    /**
     * Register a driver instance or class string under its key.
     *
     * @param  TemplateDriverInterface|class-string<TemplateDriverInterface>  $driver
     */
    public function register(string $key, TemplateDriverInterface|string $driver): self
    {
        $this->drivers[$key] = $driver;

        return $this;
    }

    public function has(string $key): bool
    {
        return isset($this->drivers[$key]);
    }

    public function get(string $key): TemplateDriverInterface
    {
        if (! $this->has($key)) {
            throw new InvalidArgumentException("Template driver [{$key}] is not registered.");
        }

        $driver = $this->drivers[$key];

        if (is_string($driver)) {
            $driver = app($driver);
            $this->drivers[$key] = $driver;
        }

        return $driver;
    }

    /**
     * Return all registered driver keys => labels (useful for admin UI dropdowns).
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $options = [];

        foreach (array_keys($this->drivers) as $key) {
            $options[$key] = $this->get($key)->label();
        }

        return $options;
    }
}