# **Saccharine Templates**

A headless, format-agnostic template versioning, context resolution, and hydration engine for Laravel.

Saccharine Templates extracts the shared templating lifecycle (drafts, temporal effective dates, reusable data resolvers, and pluggable rendering drivers) into a lightweight core package. It is designed to serve as the foundational layer for channel-specific packages (such as `saccharine/documents` for PDFs or communications modules for email/SMS) as well as automated workflow orchestrators like `saccharine/bpmn`.

*Status: `v0.1.0-alpha`. This package is currently in active early development. The database schema, APIs, and interfaces are subject to change without notice. It is not yet recommended for production environments.*

---

## Key Features

* **Temporal Template Versioning:** Separates stable `Template` containers from immutable `TemplateVersion` records with `draft`, `published`, and `archived` states and `effective_from`/`effective_until` cut-over windows.
* **Pluggable Driver Registry:** Ships with native `blade` and `markdown` drivers while exposing `TemplateDriverRegistry` so downstream packages can register custom or binary drivers (e.g., `fillable_pdf`, `.docx`, `.xlsx`) without bloating the core.
* **Composable Data Contexts:** Uses a domain-agnostic `TemplateContext` slot container supporting both nested arrays (`toArray()` for Blade/HTML) and dot-notation flattened arrays (`toFlatArray()` for fillable PDFs), with immutable `merge()` support and seamless `spatie/laravel-data` compatibility.
* **Reusable Context Resolvers:** Bind a `ContextResolverInterface` implementation directly to a `TemplateVersion` so headless callers (like BPMN service tasks) only need to pass lightweight record pointers and receive fresh data at render time.
* **Batch Hydration & Memoization:** Hydrate multiple templates in a single pass via `renderMany()`, automatically memoizing shared context resolvers so database queries are only executed once per run.
* **Typed Domain Exceptions:** Throws explicit exceptions (`TemplateNotFoundException`, `NoActiveVersionException`, `InvalidContextResolverException`) for clean error handling in queues, APIs, and BPMN error boundaries.
* **Headless First, Filament Ready:** Zero UI dependencies required. Optionally register `SaccharineTemplatesPlugin` to manage templates and versions inside a Filament admin panel.

---

## Architecture Overview

1. **`Template` & `TemplateVersion`:** The database ledger managing machine keys, categories, tags, publishing states, effective dates, and version-specific driver/resolver bindings.
2. **`TemplateContext` & `ContextResolverInterface`:** The data assembly layer that turns Eloquent models, DTOs, or workflow variables into predictable, namespaced payloads.
3. **`TemplateDriverRegistry` & `TemplateDriverInterface`:** The extension point that maps driver keys (`blade`, `markdown`, `fillable_pdf`, etc.) to their concrete rendering implementations.
4. **`TemplateEngine`:** The stateless entry point (`renderRaw`, `renderVersion`, `renderByKey`, `renderMany`) that coordinates version lookup, context resolution, and driver execution.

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

### Registering a Custom Driver

Downstream packages or host applications can register additional drivers in a `ServiceProvider::boot()` method:

```php
use Saccharine\Templates\Support\TemplateDriverRegistry;

$this->app->make(TemplateDriverRegistry::class)
    ->register('fillable_pdf', FillablePdfDriver::class);
```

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