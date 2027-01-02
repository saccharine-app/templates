# **Saccharine Templates**

A headless, format-agnostic template versioning, context resolution, and hydration engine for Laravel.

Saccharine Templates extracts the shared templating lifecycle—drafts, temporal effective dates, immutable published history, reusable data resolvers, lazy ambient providers, and pluggable rendering drivers—into a lightweight core package. It serves as the foundational layer for channel-specific packages (such as `saccharine/documents` for PDFs and e-signature envelopes) as well as process orchestrators like `saccharine/bpmn`.

* **Status:** `v0.2.0-alpha` — Active early development. The database schema, APIs, and interfaces are subject to change without notice and are not yet recommended for production environments.

---

## Quickstart

### 1. Install & Migrate

```bash
composer require saccharine/templates
php artisan vendor:publish --tag="templates-config"
php artisan migrate
```

### 2. Hydrate Ad-Hoc or Versioned Templates

```php
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;

$engine = app(TemplateEngine::class);

// Ad-hoc rendering
$html = $engine->renderRaw(
    '<h1>Hello {{ $client["name"] }}</h1>',
    ['client' => ['name' => 'Acme Corp']],
    driver: 'blade',
);

// Versioned template lifecycle
$manager = app(TemplateVersionManager::class);
$template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

$draft = $manager->createDraft($template, [
    'driver' => 'blade',
    'content' => '<h1>Contract v1 for {{ $client["name"] }}</h1>',
]);

$manager->publish($draft);

// Render the active published version (or preview a specific draft via versionId)
$output = $engine->renderByKey('doc.contract', input: ['client' => ['name' => 'Acme Corp']]);
```

---

## Key Features

* **Temporal & Immutable Versioning:** Separates stable `Template` containers from `TemplateVersion` records with `draft`, `published`, and `archived` states, `effective_from`/`effective_until` windows, and model-level immutability guardrails.
* **Transactional Lifecycle Manager & Events:** `TemplateVersionManager` handles sequential drafts, cloning, pre-publish driver validation, transactional publishing (auto-closing overlapping active versions), archiving, and append-only or in-place rollbacks—dispatching `TemplateVersionPublished`, `TemplateVersionArchived`, and `TemplateRendered`.
* **Safe Drafts & Permission Gates:** Opt-in Gate/Policy enforcement (`TemplateAuthorizer`, `TemplateVersionPolicy`) restricts code-executing drivers (`blade`, `markdown`) to developers and supports dual-control publish approval without breaking headless queue workers.
* **Pluggable, Sandboxed & Office Drivers:** Ships with `blade` and `markdown` core drivers plus opt-in sandboxed `twig`, Word (`.docx`), and Excel (`.xlsx`) drivers—all supporting `ValidatableDriverInterface` and custom registration via `TemplateDriverRegistry`.
* **Composable Data Contexts:** `TemplateContext` supports nested arrays (`toArray()`), dot-notation flattening (`toFlatArray()`), immutable recursive `merge()`, and `spatie/laravel-data` / `Arrayable` normalization.
* **Reusable & Self-Documenting Resolvers:** Bind `ContextResolverInterface` (or `DocumentedContextResolverInterface`) to a version so headless callers only pass lightweight record pointers.
* **Lazy Ambient Context & Batch Memoization:** Register global default slots via `AmbientContextRegistry` (evaluated only when requested, never overriding explicit data) and hydrate template packets in a single memoized pass with `renderMany()`.
* **Typed Domain Exceptions:** Explicit exceptions for missing templates, missing active versions, invalid resolvers, immutability violations, and driver validation failures.
* **Headless First, Filament Ready:** Zero UI dependencies required; optionally register `SaccharineTemplatesPlugin` in any Filament panel.

---

## Technical Requirements

* **PHP:** `^8.4`
* **Laravel Framework:** `^13.0`
* **Optional:** `spatie/laravel-data`, `filament/filament`

---

## Documentation

Full documentation is available in this repository and online at [saccharine.app/templates/docs](https://saccharine.app/templates/docs/introduction):

* [Introduction & Overview](docs/01_introduction.md): Architecture, database schema, and core design principles.
* [Quickstart Guide](docs/02_quickstart.md): Installation, configuration, basic rendering, and optional Filament setup.
* [Versioning & Lifecycle](docs/03_versioning_and_lifecycle.md): Drafts, temporal cut-overs, immutability guardrails, rollbacks, and events.
* [Context, Resolvers & Batch Hydration](docs/04_context_and_hydration.md): `TemplateContext`, resolvers, lazy ambient providers, and `renderMany()` memoization.
* [Custom Drivers, Validation & Filament](docs/05_drivers_and_extensions.md): Custom drivers, `ValidatableDriverInterface`, exception reference, and Filament integration.

---

## Development & Testing

This package uses Pest PHP and Orchestra Testbench:

```bash
vendor/bin/pest
```

---

## License

This package is open-source software licensed under the [MIT License](LICENSE.md).
