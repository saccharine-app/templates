---
section: docs_content
title: Context, Resolvers & Batch Hydration
description: Compose template payloads with TemplateContext, reusable ContextResolvers, lazy AmbientContextProviders, and memoized renderMany batches.
sectionTitle: Core Concepts
order: 4
package: templates
updated: 2027-01-01
---

# Context, Resolvers & Batch Hydration

Templates are only as clean as the data passed into them. `saccharine/templates` provides a three-layer data assembly model—`TemplateContext`, reusable `ContextResolverInterface` classes, and lazy `AmbientContextRegistry` providers—so callers never leak raw Eloquent models or duplicate database queries across renders.

---

## `TemplateContext`

`Saccharine\Templates\Support\TemplateContext` is a domain-agnostic slot container keyed by namespace (such as `order`, `client`, or `system`).

```php
use Saccharine\Templates\Support\TemplateContext;

$context = (new TemplateContext())
    ->add('order', ['reference' => 'ORD-1042', 'total' => 250])
    ->add('client', $clientDataDto); // Any Arrayable or spatie/laravel-data DTO
```

### Normalization: Nested vs. Flattened Output

Drivers choose the output shape that matches their rendering engine:

* **`$context->toArray()`:** Returns a nested associative array suitable for Blade, HTML, and Markdown templates (e.g., `{{ $order['reference'] }}`). Any slot value implementing `Illuminate\Contracts\Support\Arrayable` or exposing a `toArray()` method (including `spatie/laravel-data` objects) is normalized automatically.
* **`$context->toFlatArray()`:** Returns a dot-notation flattened array via `Arr::dot()`—ideal for fillable PDF form fields (`pdftk`) or flat key-value substitutions:

```php
$context->toFlatArray();
// [
//     'order.reference' => 'ORD-1042',
//     'order.total' => 250,
//     'client.name' => 'Acme Corp',
// ]
```

### Immutable Merging

Use `merge()` to layer overrides or additional slots onto an existing context without mutating the original instance:

```php
$extended = $baseContext->merge([
    'order' => ['discount' => 25],
    'meta' => ['preview' => true],
]);
```

When both the existing slot and the incoming slot are arrays, `merge()` combines them via `array_replace_recursive()` so sibling keys are preserved while matching leaf keys are overridden.

---

## Reusable Context Resolvers

When headless callers (such as a queue job or a `saccharine/bpmn` service task) trigger a render, they often only hold lightweight identifiers like `['order_id' => 42]`. Binding a `ContextResolverInterface` class directly to `template_versions.resolver_class` lets the template fetch fresh, consistent data at render time.

### Implementing `ContextResolverInterface`

```php
namespace App\Templates\Resolvers;

use App\Models\Order;
use Saccharine\Templates\Contracts\ContextResolverInterface;
use Saccharine\Templates\Support\TemplateContext;

class OrderContextResolver implements ContextResolverInterface
{
    public function resolve(array $input): TemplateContext
    {
        $order = Order::with('client')->findOrFail($input['order_id']);

        return (new TemplateContext())
            ->add('order', [
                'reference' => $order->reference,
                'total' => $order->total,
            ])
            ->add('client', [
                'name' => $order->client->name,
                'email' => $order->client->email,
            ]);
    }
}
```

Resolvers are instantiated via Laravel's service container (`app($resolverClass)`), so constructor dependency injection works out of the box. If a configured class does not implement `ContextResolverInterface`, `TemplateEngine` throws `InvalidContextResolverException`.

### Self-Documenting Resolvers (`DocumentedContextResolverInterface`)

Implement `DocumentedContextResolverInterface` (which extends `ContextResolverInterface`) when you want admin UIs, variable cheat sheets, linters, or automated dry-run previews to introspect a resolver:

```php
namespace App\Templates\Resolvers;

use Saccharine\Templates\Contracts\DocumentedContextResolverInterface;
use Saccharine\Templates\Support\TemplateContext;

class OrderContextResolver implements DocumentedContextResolverInterface
{
    public function resolve(array $input): TemplateContext
    {
        // ...
    }

    public function availableVariables(): array
    {
        return [
            'order.reference' => 'Unique order reference number',
            'order.total' => 'Formatted order total',
            'client.name' => 'Full legal name of the client',
        ];
    }

    public function sampleInput(): array
    {
        return ['order_id' => 1];
    }
}
```

---

## Lazy Ambient Context Providers

Many templates rely on shared ambient values—such as `system.generated_at`, `organization.legal_name`, or tenant branding—that should not have to be passed manually into every call or loaded when a template does not use them.

### Registering Ambient Providers

Register providers in `config/templates.php`:

```php
'ambient_providers' => [
    'organization' => \App\Templates\Ambient\OrganizationAmbientProvider::class,
],
```

Or programmatically in a `ServiceProvider::boot()` method using either a class implementing `AmbientContextProviderInterface`, an instance, or a lazy closure:

```php
use Saccharine\Templates\Support\AmbientContextRegistry;

$registry = $this->app->make(AmbientContextRegistry::class);

$registry->register('system', fn (array $input) => [
    'generated_at' => now()->toDateTimeString(),
    'app_name' => config('app.name'),
]);
```

For reusable class-based providers, implement `Saccharine\Templates\Contracts\AmbientContextProviderInterface`:

```php
namespace App\Templates\Ambient;

use Saccharine\Templates\Contracts\AmbientContextProviderInterface;

class OrganizationAmbientProvider implements AmbientContextProviderInterface
{
    public function namespace(): string
    {
        return 'organization';
    }

    public function resolve(array $input = []): mixed
    {
        return [
            'name' => 'Acme Holdings LLC',
            'support_email' => 'support@acme.test',
        ];
    }
}
```

### Opt-In Evaluation & Precedence Rules

Ambient providers are **strictly lazy**: they are never executed unless requested by either:
1. The template version's metadata: `$version->meta = ['ambient_slots' => ['system', 'organization']]`, or
2. An explicit `ambientSlots: ['system']` argument passed to `renderByKey()`, `renderVersion()`, `renderMany()`, or `renderRaw()`.

**Explicit data always wins.** Ambient slots are merged underneath the resolved context (`$ambient->merge($resolved)`), so any explicit context value or resolver output overrides ambient defaults with the same key.

---

## Batch Hydration & Memoization (`renderMany`)

When generating a document packet (for example, a welcome email, a PDF invoice, and a cover sheet for the same order), use `TemplateEngine::renderMany()`:

```php
use Saccharine\Templates\TemplateEngine;

$engine = app(TemplateEngine::class);

$outputs = $engine->renderMany(
    keys: ['packet.email', 'packet.invoice', 'packet.cover_sheet'],
    input: ['order_id' => 42],
);

// $outputs['packet.email'], $outputs['packet.invoice'], ...
```

During a `renderMany()` pass:
* **Resolver memoization:** Each unique `(resolver_class, input)` combination is resolved once and reused across every template in the batch that shares that resolver.
* **Ambient memoization:** Each unique `(namespace, input)` ambient slot is resolved once per batch.
* **Shared context layering:** If you also pass a `$sharedContext`, each template's resolved context is immutably merged on top of `$sharedContext`, with requested ambient slots layered underneath.
