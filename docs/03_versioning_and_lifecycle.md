---
section: docs_content
title: Versioning & Lifecycle
description: Manage template drafts, temporal effective windows, immutable published history, rollbacks, and lifecycle events with TemplateVersionManager.
sectionTitle: Core Concepts
order: 3
package: templates
updated: 2027-01-01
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

## Listening to Lifecycle Events

`Saccharine\Templates\Events\TemplateVersionPublished` is dispatched whenever a version is published or rolled back. It carries a `public readonly TemplateVersion $version` property and uses `Dispatchable` and `SerializesModels`:

```php
use Illuminate\Support\Facades\Event;
use Saccharine\Templates\Events\TemplateVersionPublished;

Event::listen(TemplateVersionPublished::class, function (TemplateVersionPublished $event) {
    logger()->info('Published template version', [
        'template' => $event->version->template->key,
        'version' => $event->version->version_number,
        'effective_from' => $event->version->effective_from?->toIso8601String(),
    ]);
});
```
