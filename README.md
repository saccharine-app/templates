# **Saccharine Templates**

A headless, format-agnostic template versioning, context resolution, and hydration engine for Laravel.

Saccharine Templates extracts the shared templating lifecycle—drafts, temporal effective dates, immutable published history, reusable data resolvers, and pluggable rendering drivers—into a lightweight core package. It is designed to serve as the foundational layer for channel-specific packages (such as `saccharine/documents` for PDFs or communications modules for email/SMS) as well as automated workflow orchestrators like `saccharine/bpmn`.

*Status: `v0.1.0-alpha`. This package is currently in active early development. The database schema, APIs, and interfaces are subject to change without notice. It is not yet recommended for production environments.*

---

## Key Features

* **Temporal & Immutable Versioning:** Separates stable `Template` containers from `TemplateVersion` records with `draft`, `published`, and `archived` states and `effective_from`/`effective_until` cut-over windows. Model-level guardrails prevent modifying payloads or deleting published/archived versions regardless of caller.
* **Version Lifecycle Manager:** `TemplateVersionManager` handles sequential draft creation, cloning, transactional publishing (auto-closing overlapping active versions), archiving, and append-only rollbacks (cloning forward by default, with optional in-place revert), dispatching `TemplateVersionPublished` on publish.
* **Pluggable Driver Registry:** Ships with native `blade` and `markdown` drivers while exposing `TemplateDriverRegistry` so downstream packages can register custom or binary drivers (e.g., `fillable_pdf`, `.docx`, `.xlsx`, sandboxed Twig) without bloating the core.
* **Composable Data Contexts:** Uses a domain-agnostic `TemplateContext` slot container supporting both nested arrays (`toArray()` for Blade/HTML) and dot-notation flattened arrays (`toFlatArray()` for fillable PDFs), with immutable `merge()` support and `spatie/laravel-data` compatibility.
* **Reusable Context Resolvers:** Bind a `ContextResolverInterface` implementation directly to a `TemplateVersion` so headless callers (like BPMN service tasks) only need to pass lightweight record pointers and receive fresh data at render time.
* **Lazy Ambient Context Providers:** Register global default slots (e.g., `system`, `organization`) via `AmbientContextRegistry` or `config/templates.php`. Providers are evaluated only when requested by a template version's metadata or caller, never overriding explicit context data.
* **Batch Hydration & Memoization:** Hydrate multiple templates in a single pass via `renderMany()`, automatically memoizing both context resolvers and ambient providers so shared queries execute once per run.
* **Typed Domain Exceptions:** Throws explicit exceptions (`TemplateNotFoundException`, `NoActiveVersionException`, `InvalidContextResolverException`, `ImmutableTemplateVersionException`) for clean error handling in queues, APIs, and BPMN error boundaries.
* **Headless First, Filament Ready:** Zero UI dependencies required. Optionally register `SaccharineTemplatesPlugin` to manage templates and versions inside a Filament admin panel.

---

## Architecture Overview

1. **`Template` & `TemplateVersion`:** The database ledger managing machine keys, categories, tags, publishing states, effective dates, and version-specific driver/resolver bindings, with model-level immutability enforcement.
2. **`TemplateVersionManager`:** Transactional orchestrator for creating drafts, cloning, publishing, archiving, rolling back, and firing lifecycle events (`TemplateVersionPublished`).
3. **`TemplateContext`, `ContextResolverInterface` & `AmbientContextRegistry`:** The data assembly layer that turns Eloquent models, DTOs, workflow variables, and lazy global slots into predictable, namespaced payloads.
4. **`TemplateDriverRegistry` & `TemplateDriverInterface`:** The extension point that maps driver keys (`blade`, `markdown`, `fillable_pdf`, etc.) to their concrete rendering implementations.
5. **`TemplateEngine`:** The stateless entry point (`renderRaw`, `renderVersion`, `renderByKey`, `renderMany`) that coordinates version lookup, context resolution, ambient slot injection, and driver execution.

---

## Installation

Install the package via Composer:

```bash
composer require saccharine/templates
```

Publish the package configuration and run migrations:

```bash
php artisan vendor:publish --tag="templates-config"
php artisan migrate
```

If your host application uses Filament, register the optional plugin in your Panel Provider:

```php
use Saccharine\Templates\Filament\SaccharineTemplatesPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(SaccharineTemplatesPlugin::make());
}
```

## Basic Usage

### Ad-Hoc Hydration

```php
use Saccharine\Templates\TemplateEngine;

$engine = app(TemplateEngine::class);

$html =$engine->renderRaw(
    '<h1>Hello {{ $client["name"] }}</h1>',
    ['client' => ['name' => 'Acme Corp']],
    driver: 'blade',
);
```

### Key-Based & Batch Rendering

```php
use Saccharine\Templates\TemplateEngine;

$engine = app(TemplateEngine::class);

// Render the currently active published version
$body =$engine->renderByKey('email.welcome', input: ['order_id' => 42]);

// Preview a specific draft version
$draft = $engine->renderByKey('doc.contract', input: ['order_id' => 42], versionId:$draftUuid);

// Hydrate multiple templates in one pass (shared resolvers are queried once)
$outputs =$engine->renderMany(
    ['packet.email', 'packet.invoice'],
    input: ['order_id' => 42],
);
```

### Managing Template Versions

```php
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\TemplateVersionManager;

$manager = app(TemplateVersionManager::class);
$template = Template::where('key', 'doc.contract')->firstOrFail();

$draft = $manager->createDraft($template, [
    'driver' => 'blade',
    'content' => '<h1>Contract v1</h1>',
]);

// Publish immediately (closes out any overlapping active version and dispatches TemplateVersionPublished)
$v1 = $manager->publish($draft);

// Clone a published version to safely iterate on a new draft
$v2Draft = $manager->cloneAsDraft($v1);
$v2Draft->update(['content' => '<h1>Contract v2</h1>']);
$v2 = $manager->publish($v2Draft, effectiveFrom: now()->addDays(7));

// Roll back by cloning v1 forward as v3 (preserves append-only audit history)
$v3 = $manager->rollback($v1);
```

### Registering Custom Drivers & Ambient Providers

Downstream packages or host applications can extend the package in a ServiceProvider::boot() method:

```php
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\Support\TemplateDriverRegistry;

$this->app->make(TemplateDriverRegistry::class)
    ->register('fillable_pdf', FillablePdfDriver::class);

$this->app->make(AmbientContextRegistry::class)
    ->register('system', fn () => ['generated_at' => now()->toDateTimeString()]);
```

Template versions opt into ambient slots via meta['ambient_slots'] (e.g., ['system']), or callers can pass ambientSlots: ['system'] directly to TemplateEngine.

## Technical Requirements

* PHP: `^8.4`
* Laravel Framework: `^13.0`
* Optional: `spatie/laravel-data` (for typed DTOs in `TemplateContext`), `filament/filament` (for admin UI management)

## Development & Testing

This package uses Pest PHP and Orchestra Testbench for unit and feature testing.

To run the test suite:

```bash
vendor/bin/pest
```

## License

This package is open-source software licensed under the MIT License.