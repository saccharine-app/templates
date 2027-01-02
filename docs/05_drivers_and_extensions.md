---
section: docs_content
title: Custom Drivers, Validation & Filament
description: Extend Saccharine Templates with custom text or binary drivers, pre-publish validation, typed exception handling, and Filament v5 admin resources.
sectionTitle: Extending & Integrations
order: 5
package: templates
updated: 2027-01-02
---

# Custom Drivers, Validation & Filament

`saccharine/templates` ships with two text-based drivers (`blade` and `markdown`) and is built to be extended by downstream packages or host applications for any output format—HTML, PDFs, Word documents, spreadsheets, or sandboxed template languages.

---

## Built-In & Opt-In Drivers

| Key | Class | `isTextBased()` | Requirement | Behavior |
| :--- | :--- | :---: | :--- | :--- |
| `blade` | `BladeTemplateDriver` | `true` | Core | Compiles `$version->content` with `Blade::render()` using `$context->toArray()`. |
| `markdown` | `MarkdownTemplateDriver` | `true` | Core | Compiles `$version->content` with `Blade::render()`, then renders HTML via `Str::markdown()`. |
| `twig` | `TwigTemplateDriver` | `true` | `twig/twig` | Sandboxed Twig 3 engine with strict allowlists, `strict_variables`, and line-numbered pre-publish validation. |
| `docx` | `DocxTemplateDriver` | `false` | `phpoffice/phpword` | Hydrates `.docx` `${key.path}` placeholders and repeating table rows (`clone_rows`), returning `.docx` bytes. |
| `xlsx` | `XlsxTemplateDriver` | `false` | `phpoffice/phpspreadsheet` | Hydrates `.xlsx` `${key.path}` cells while preserving numeric types and Excel formulas, returning `.xlsx` bytes. |

---

## Opt-In Sandboxed Twig Driver

The `TwigTemplateDriver` lets non-developer managers author templates with `if` / `for` loops and formatting filters safely, without exposing PHP execution. Install Twig and enable the driver in `config/templates.php`:

```bash
composer require twig/twig
```

```php
// config/templates.php
'drivers' => [
    'blade' => \Saccharine\Templates\Drivers\BladeTemplateDriver::class,
    'markdown' => \Saccharine\Templates\Drivers\MarkdownTemplateDriver::class,
    'twig' => \Saccharine\Templates\Drivers\TwigTemplateDriver::class,
],
```

`TwigTemplateDriver` enforces `Twig\Sandbox\SecurityPolicy` globally (blocking tags like `include`/`extends`, functions like `constant`/`dump`, and filters like `raw`) and sets `strict_variables => true` by default. Customize the allowlist under `config('templates.twig')`. Because it implements `ValidatableDriverInterface`, syntax errors and disallowed tags/filters/functions are rejected at publish time with line-numbered errors.

---

## Opt-In Office Drivers (`.docx` & `.xlsx`)

Allow business users to edit wording or pricing sheets in Microsoft Word or Excel and upload the binary asset directly:

```bash
composer require phpoffice/phpword        # For DocxTemplateDriver (.docx)
composer require phpoffice/phpspreadsheet # For XlsxTemplateDriver (.xlsx)
```

Register either or both drivers in `config/templates.php` or `TemplateDriverRegistry`:

```php
'drivers' => [
    'blade' => \Saccharine\Templates\Drivers\BladeTemplateDriver::class,
    'markdown' => \Saccharine\Templates\Drivers\MarkdownTemplateDriver::class,
    'docx' => \Saccharine\Templates\Drivers\DocxTemplateDriver::class,
    'xlsx' => \Saccharine\Templates\Drivers\XlsxTemplateDriver::class,
],
```

* **Word (`.docx`):** Replaces `${key.path}` tokens using `$context->toFlatArray()`. For repeating table rows, set `$version->meta['clone_rows'] = ['items' => 'item.name']` to call `TemplateProcessor::cloneRowAndSetValues()` automatically.
* **Excel (`.xlsx`):** Replaces `${key.path}` tokens across all worksheets, skips formula cells starting with `=`, and preserves numeric cell types when a cell contains a single numeric placeholder so downstream `SUM()`/`AVERAGE()` formulas recalculate accurately.
* **Pre-publish validation:** Both drivers implement `ValidatableDriverInterface` and `AcceptsUploadedAssetsInterface`, verifying the uploaded file opens cleanly and flagging unknown `${...}` placeholders whenever the version's resolver implements `DocumentedContextResolverInterface`.

---

## Building a Custom Driver

Implement `Saccharine\Templates\Contracts\TemplateDriverInterface` to support a new rendering engine or binary template format (for example, a `fillable_pdf` driver in `saccharine/documents`):

```php
namespace App\Templates\Drivers;

use Illuminate\Support\Facades\Storage;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;

class FillablePdfDriver implements TemplateDriverInterface
{
    public function key(): string
    {
        return 'fillable_pdf';
    }

    public function label(): string
    {
        return 'Fillable PDF (AcroForm)';
    }

    public function isTextBased(): bool
    {
        // Signals that this driver reads from asset_path rather than content
        return false;
    }

    public function render(TemplateVersion $version, TemplateContext $context): string
    {
        $sourcePath = Storage::path((string) $version->asset_path);

        return $this->renderRaw($sourcePath, $context);
    }

    public function renderRaw(string $source, TemplateContext $context): string
    {
        // Use dot-notation flattened fields for PDF form filling
        $fields = $context->toFlatArray();

        return $this->fillPdfFields($source, $fields);
    }
}
```

### Registering Drivers

Register your driver in a `ServiceProvider::boot()` method via `TemplateDriverRegistry` (or add it to `config/templates.php` under `drivers`):

```php
use App\Templates\Drivers\FillablePdfDriver;
use Saccharine\Templates\Support\TemplateDriverRegistry;

public function boot(): void
{
    $this->app->make(TemplateDriverRegistry::class)
        ->register('fillable_pdf', FillablePdfDriver::class);
}
```

Drivers registered as class strings are lazily instantiated through Laravel's container on first use and cached for the request/worker lifecycle.

---

## Pre-Publish Driver Validation

Drivers can opt into automatic validation before a draft is published by implementing `Saccharine\Templates\Contracts\ValidatableDriverInterface`:

```php
namespace App\Templates\Drivers;

use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Models\TemplateVersion;

class StrictBladeDriver extends BladeTemplateDriver implements ValidatableDriverInterface
{
    public function validate(TemplateVersion $version): array
    {
        $errors = [];

        if (str_contains((string) $version->content, '@php')) {
            $errors[] = 'Raw @php directives are disallowed in user-authored templates.';
        }

        return $errors;
    }
}
```

When `TemplateVersionManager::publish()` is called:
* If `validate()` returns an empty array `[]`, publishing proceeds normally.
* If `validate()` returns one or more error messages, publishing is aborted before opening the database transaction and `TemplateValidationException` is thrown.
* Inspect `$exception->version` and `$exception->errors` to display actionable feedback in APIs, Filament notifications, or CLI commands.

---

## Typed Exception Reference

All failure modes throw explicit domain exceptions under `Saccharine\Templates\Exceptions` so queue workers, HTTP controllers, and `saccharine/bpmn` Error Boundary Events can catch and handle them cleanly:

| Exception | Base Class | When It Is Thrown |
| :--- | :--- | :--- |
| `TemplateNotFoundException` | `RuntimeException` | `renderByKey()` or `renderMany()` cannot find an active `Template` with the given machine key. |
| `NoActiveVersionException` | `RuntimeException` | The template exists, but no `published` version matches `$asOf` (or the requested `$versionId` does not belong to the template). |
| `InvalidContextResolverException` | `InvalidArgumentException` | `template_versions.resolver_class` resolves to a class that does not implement `ContextResolverInterface`. |
| `ImmutableTemplateVersionException` | `RuntimeException` | Attempting to modify payload fields on a published/archived version, delete a non-draft version, or call `publish()` on a non-draft version. |
| `TemplateValidationException` | `RuntimeException` | A `ValidatableDriverInterface` returned validation errors during `TemplateVersionManager::publish()`. Exposes `public readonly TemplateVersion $version` and `public readonly array $errors`. |
| `UnauthorizedTemplateActionException` | `AuthorizationException` | Permission enforcement is enabled and the actor lacks the required Gate ability (e.g. `templates.manage-code`) or violated dual-approval rules. |

Additionally, requesting an unregistered driver key from `TemplateDriverRegistry::get()` throws `InvalidArgumentException`.

---

## Filament Admin Integration

Register `SaccharineTemplatesPlugin` in any Filament Panel Provider to manage templates and versions visually:

```php
use Filament\Panel;
use Saccharine\Templates\Filament\SaccharineTemplatesPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->plugin(SaccharineTemplatesPlugin::make());
}
```

### What `TemplateResource` Provides

* **Template metadata:** Manage `name`, unique machine `key`, `TemplateCategory` assignment, `tags`, and `is_active` toggle.
* **Version repeater:** Create and inspect versions ordered by `version_number` with status (`draft`, `published`, `archived`), driver dropdown populated dynamically from `TemplateDriverRegistry::options()`, `resolver_class`, and `effective_from` / `effective_until` pickers.
* **Adaptive payload inputs:** Automatically switches between a syntax-highlighted `CodeEditor` (HTML or Markdown mode) when `$driver->isTextBased()` is `true`, and a `FileUpload` field (`templates` directory, PDFs up to 10 MB) when `isTextBased()` is `false`.
