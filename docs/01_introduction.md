---
section: docs_content
title: Introduction & Overview
description: Saccharine Templates is a headless, format-agnostic template versioning, context resolution, and hydration engine for Laravel.
sectionTitle: Getting Started
order: 1
package: templates
updated: 2027-01-01
---

# Introduction: Headless Templating for Laravel

`saccharine/templates` is a headless, format-agnostic template versioning, context resolution, and hydration engine for Laravel.

It extracts the shared templating lifecycle—drafts, temporal effective dates, immutable published history, reusable data resolvers, lazy ambient providers, and pluggable rendering drivers—into a lightweight core package with zero frontend or PDF engine lock-in.

---

## Why a Headless Template Core?

Most Laravel applications end up duplicating template storage and rendering logic across multiple domains: transactional emails, PDF contracts, compliance forms, SMS notifications, and automated workflow outputs. Each channel tends to reinvent versioning, variable mapping, and audit history.

**`saccharine/templates` centralizes the lifecycle while delegating rendering to pluggable drivers.** It serves as the foundational layer for channel-specific packages (such as `saccharine/documents` for PDFs and e-signature envelopes) as well as process orchestrators like `saccharine/bpmn`.

---

## Architecture Overview

```mermaid
flowchart LR
    Caller["Caller (App / Queue / BPMN)"] --> Engine["TemplateEngine"]
    Engine --> Ledger["Template & TemplateVersion Ledger"]
    Engine --> Resolver["ContextResolverInterface"]
    Engine --> Ambient["AmbientContextRegistry"]
    Resolver --> Context["TemplateContext"]
    Ambient --> Context
    Ledger --> Driver["TemplateDriverRegistry"]
    Context --> Driver
    Driver --> Output["Rendered Output (HTML, Markdown, PDF bytes, ...)"]
```

The package is organized around five core primitives:

1. **`Template` & `TemplateVersion`:** Eloquent models backed by UUID primary keys that separate stable machine keys (`email.welcome`, `doc.contract`) from versioned payloads, publishing states (`draft`, `published`, `archived`), and temporal effective windows (`effective_from` / `effective_until`).
2. **`TemplateVersionManager`:** A transactional service that orchestrates sequential draft creation, cloning, pre-publish validation, overlapping-version cut-over, archiving, append-only rollbacks, and the `TemplateVersionPublished` domain event.
3. **`TemplateContext`, `ContextResolverInterface` & `AmbientContextRegistry`:** A composable data layer that normalizes Eloquent models, arrays, and `spatie/laravel-data` DTOs into namespaced slots, supports dot-notation flattening for binary form drivers, and lazily resolves shared ambient slots.
4. **`TemplateDriverRegistry` & `TemplateDriverInterface`:** The extension point mapping driver keys (`blade`, `markdown`, `fillable_pdf`, etc.) to text-based or binary rendering engines, with optional pre-publish validation via `ValidatableDriverInterface`.
5. **`TemplateEngine`:** The stateless entry point (`renderRaw`, `renderVersion`, `renderByKey`, `renderMany`) that ties version lookup, context assembly, batch memoization, and driver execution together.

---

## Database Schema

Running `php artisan migrate` creates three tables:

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `template_categories` | Optional organizational groupings for templates. | `id`, `name` |
| `templates` | Stable template container referenced by callers. | `id` (UUID), `template_category_id`, `name`, `key` (unique, nullable), `is_active`, `tags` (`jsonb`) |
| `template_versions` | Versioned payloads with temporal windows and driver/resolver bindings. | `id` (UUID), `template_id`, `status`, `version_number` (unique per template), `effective_from`, `effective_until`, `driver`, `resolver_class`, `content`, `asset_path`, `meta` (`jsonb`) |

---

## Core Design Principles

### Immutability at the Model Layer
Once a `TemplateVersion` leaves `draft` status, model-level Eloquent observers block mutations to its payload fields (`driver`, `resolver_class`, `content`, `asset_path`, `meta`, `version_number`) and prevent deletion regardless of whether changes originate from a controller, artisan command, or admin panel.

### Temporal Auditability
Rather than overwriting templates in place, publishing a new version closes out overlapping active versions at the cut-over timestamp. Callers can resolve whatever version is active *now*, render historical snapshots `asOf` a past timestamp, or schedule future effective dates ahead of time.

### Headless First, Optional Admin UI
The core package has zero UI dependencies (`illuminate/support` only). Applications using Filament v5 can opt into `SaccharineTemplatesPlugin` to manage templates and versions inside an admin panel without affecting headless workers or APIs.
