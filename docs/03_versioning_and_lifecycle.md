---
section: docs_content
title: Versioning & Lifecycle
description: Manage template drafts, temporal effective windows, immutable published history, rollbacks, and lifecycle events with TemplateVersionManager.
sectionTitle: Core Concepts
order: 3
package: templates
updated: 2027-01-02
---

# Versioning & Lifecycle

`saccharine/templates` separates the stable identity of a template (`Template`) from its evolving snapshots (`TemplateVersion`). This design ensures that historical outputs remain auditable and that upcoming template changes can be drafted, previewed, and scheduled safely.

---

## Version States

Every `TemplateVersion` transitions through three statuses:

| Status | Mutable Payload? | Deletable? | Eligible for `activeVersion()`? |
| :--- | :---: | :---: | :---: |
| `draft` | Yes | Yes | No (previewable via explicit `versionId`) |
| `published` | No | No | Yes, within `[effective_from, effective_until)` |
| `archived` | No | No | No |

Helper methods are available directly on the model: `$version->isDraft()`, `$version->isPublished()`, and `$version->isArchived()`.

---

## Model-Level Immutability Guardrails

Immutability is enforced inside `TemplateVersion::booted()` so no caller—whether a service class, controller, queue job, or admin form—can accidentally corrupt published history:

* **Updating a non-draft version:** Attempting to modify any payload column (`driver`, `resolver_class`, `content`, `asset_path`, `meta`, or `version_number`) throws `ImmutableTemplateVersionException::cannotModifyPublished()`. Lifecycle metadata fields (`status`, `effective_from`, `effective_until`) remain updatable so versions can be archived or closed out cleanly.
* **Deleting a non-draft version:** Attempting to delete a `published` or `archived` version throws `ImmutableTemplateVersionException::cannotDeletePublished()`. Archive obsolete versions instead.

---

## Managing Versions with `TemplateVersionManager`

Inject or resolve `Saccharine\Templates\TemplateVersionManager` to run all lifecycle transitions inside database transactions.

### Creating and Cloning Drafts

```php
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\TemplateVersionManager;

$manager = app(TemplateVersionManager::class);
$template = Template::where('key', 'doc.contract')->firstOrFail();

// Creates version_number = max + 1 with status = 'draft'
$draft = $manager->createDraft($template, [
    'driver' => 'blade',
    'content' => '<h1>Service Agreement v1</h1>',
]);

// Safely iterate on an existing published version by cloning its payload into a new draft
$v2Draft = $manager->cloneAsDraft($publishedV1);
$v2Draft->update(['content' => '<h1>Service Agreement v2</h1>']);
```

`cloneAsDraft()` copies `driver`, `resolver_class`, `content`, `asset_path`, and `meta` into the next sequential draft version.

### Publishing & Scheduled Cut-Overs

```php
// Publish immediately (effective_from = now())
$v1 = $manager->publish($draft);

// Schedule a future cut-over
$v2 = $manager->publish($v2Draft, effectiveFrom: now()->addDays(7));
```

When `publish()` runs:
1. It verifies the record is in `draft` status (otherwise throwing `ImmutableTemplateVersionException::mustBeDraft()`).
2. If the version's driver implements `ValidatableDriverInterface`, it validates the draft and throws `TemplateValidationException` if any errors are reported.
3. Inside a transaction, it finds any other `published` versions on the same template whose effective window overlaps `$effectiveAt` and closes them out by setting `effective_until = $effectiveAt`.
4. It marks the draft `published` with `effective_from = $effectiveAt`.
5. After the transaction commits, it dispatches `Saccharine\Templates\Events\TemplateVersionPublished`.

### Archiving Versions

```php
$manager->archive($v1);

// Or specify an explicit end timestamp
$manager->archive($v1, effectiveUntil: now()->endOfDay());
```

Archiving sets `status = 'archived'` and populates `effective_until` (defaulting to the existing `effective_until` or `now()`).

### Rolling Back

`TemplateVersionManager::rollback()` supports two strategies:

```php
// Default ($cloneForward = true): clones $v1 forward as a new published version (e.g., v3)
// Preserves a strictly append-only audit timeline.
$v3 = $manager->rollback($v1);

// In-place revert ($cloneForward = false): archives the current active version
// and restores $v1 to 'published' with effective_until = null.
$restored = $manager->rollback($v1, cloneForward: false);
```

Both strategies accept an optional `effectiveFrom` timestamp and dispatch `TemplateVersionPublished`.

---

## Temporal Lookups & Draft Previews

`Template::activeVersion(?DateTimeInterface $at = null)` resolves the latest `published` version (ordered by `version_number` descending) where:

* `effective_from` is `null` or `<= $moment`, and
* `effective_until` is `null` or `> $moment`.

`TemplateEngine::renderByKey()` exposes both point-in-time resolution and explicit draft previews:

```php
use Saccharine\Templates\TemplateEngine;

$engine = app(TemplateEngine::class);

// Active version right now
$current = $engine->renderByKey('doc.contract', input: ['order_id' => 42]);

// Historical version effective on a past date
$historical = $engine->renderByKey(
    'doc.contract',
    input: ['order_id' => 42],
    asOf: now()->subMonths(6),
);

// Preview a specific draft or historical version UUID directly
$preview = $engine->renderByKey(
    'doc.contract',
    input: ['order_id' => 42],
    versionId: $draft->id,
);
```

---

## Listening to Lifecycle & Render Events

`saccharine/templates` dispatches three domain events under `Saccharine\Templates\Events`:

| Event | Trigger | Payload |
| :--- | :--- | :--- |
| `TemplateVersionPublished` | `TemplateVersionManager::publish()` or `rollback()` | `public readonly TemplateVersion $version` |
| `TemplateVersionArchived` | `TemplateVersionManager::archive()` or in-place `rollback(cloneForward: false)` | `public readonly TemplateVersion $version` |
| `TemplateRendered` | `TemplateEngine::renderRaw()`, `renderVersion()`, `renderByKey()`, and once per key in `renderMany()` | `driver`, `version`, `templateKey`, `durationMs`, `outputBytes`, `ambientSlots` |

```php
use Illuminate\Support\Facades\Event;
use Saccharine\Templates\Events\TemplateRendered;
use Saccharine\Templates\Events\TemplateVersionArchived;
use Saccharine\Templates\Events\TemplateVersionPublished;

Event::listen(TemplateVersionPublished::class, function (TemplateVersionPublished $event) {
    logger()->info('Published template version', [
        'template' => $event->version->template->key,
        'version' => $event->version->version_number,
    ]);
});

Event::listen(TemplateVersionArchived::class, function (TemplateVersionArchived $event) {
    logger()->info('Archived template version', ['version_id' => $event->version->id]);
});

Event::listen(TemplateRendered::class, function (TemplateRendered $event) {
    logger()->debug('Rendered template', [
        'key' => $event->templateKey,
        'driver' => $event->driver,
        'duration_ms' => $event->durationMs,
        'bytes' => $event->outputBytes,
    ]);
});
```

To suppress `TemplateRendered` in ultra-high-throughput render loops, set `events.dispatch_rendered` to `false` in `config/templates.php`.

---

## Safe Drafts & Permission Gates

Authorization enforcement is **opt-in** (`permissions.enforce => false` by default) so headless queue workers, CLI commands, and BPMN activities continue working without an authenticated user.

When enabled in `config/templates.php`, `TemplateAuthorizer` evaluates Laravel Gates before sensitive operations and throws `UnauthorizedTemplateActionException` (an `AuthorizationException` subclass) on failure:

```php
'permissions' => [
    'enforce' => true,
    'code_drivers' => ['blade', 'markdown'],
    'require_dual_approval' => true,
    'abilities' => [
        'manage_code_templates' => 'templates.manage-code',
        'publish' => 'templates.publish',
        'archive' => 'templates.archive',
        'rollback' => 'templates.rollback',
        'render_historical' => 'templates.render-historical',
    ],
],
```

### Restricting Code-Executing Drivers & Dual Approval

* **Code-driver protection:** Drivers listed in `code_drivers` (default `['blade', 'markdown']`) require the `templates.manage-code` ability when creating or cloning drafts. Non-developers can safely author sandboxed `twig`, `docx`, or `xlsx` drafts while being blocked from raw Blade execution. Filament's `TemplateResource` also hides `code_drivers` from the driver dropdown for unauthorized users.
* **Dual-control approval:** When `createDraft()` or `cloneAsDraft()` runs with an authenticated user (or explicit `actor: $user`), the author's ID is recorded in `meta['authored_by']`. With `require_dual_approval => true`, `publish()` blocks the original author from self-publishing and records the reviewer in `meta['published_by']`.
* **Headless bypass:** Trusted background jobs can bypass user gates explicitly with `$manager->withoutAuthorization(fn () => ...)`.
* **Laravel Policy:** Register `Saccharine\Templates\Policies\TemplateVersionPolicy` if you want standard `$user->can('publish', $version)` or Filament Shield checks.
