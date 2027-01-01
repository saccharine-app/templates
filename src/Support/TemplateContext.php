<?php

namespace Saccharine\Templates\Support;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

class TemplateContext
{
    /** @var array<string, mixed> */
    protected array $slots = [];

    public function add(string $namespace, mixed $value): self
    {
        $this->slots[$namespace] = $value;

        return $this;
    }

    public function get(string $namespace, mixed $default = null): mixed
    {
        return $this->slots[$namespace] ?? $default;
    }

    public function has(string $namespace): bool
    {
        return array_key_exists($namespace, $this->slots);
    }

    /**
     * Return a new TemplateContext with additional slots merged in,
     * leaving the original context untouched.
     *
     * @param  self|array<string, mixed>  $other
     */
    public function merge(self|array $other): self
    {
        $clone = clone $this;
        $incoming = $other instanceof self ? $other->slots : $other;

        foreach ($incoming as $namespace => $value) {
            $key = (string) $namespace;

            if (
                array_key_exists($key, $clone->slots)
                && is_array($clone->slots[$key])
                && is_array($value)
            ) {
                $clone->slots[$key] = array_replace_recursive($clone->slots[$key], $value);
            } else {
                $clone->slots[$key] = $value;
            }
        }

        return $clone;
    }

    /**
     * Nested array for Blade / HTML / Email templates:
     * e.g., {{ $order['reference'] }} or {{ $client['name'] }}
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_map(
            fn (mixed $value): mixed => $this->normalizeValue($value),
            $this->slots
        );
    }

    /**
     * Flattened dot-notation array for fillable PDFs (pdftk) or key-value forms:
     * e.g., ['order.reference' => 'ORD-1042', 'client.name' => 'Acme Corp']
     *
     * @return array<string, mixed>
     */
    public function toFlatArray(): array
    {
        return Arr::dot($this->toArray());
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof Arrayable) {
            return $value->toArray();
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }

        return $value;
    }
}