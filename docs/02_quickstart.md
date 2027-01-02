---
section: docs_content
title: Quickstart Guide
description: Install Saccharine Templates, run migrations, hydrate your first raw and versioned templates, and optionally register the Filament plugin.
sectionTitle: Getting Started
order: 2
package: templates
updated: 2027-01-01
---

# Quickstart Guide

Get up and running with `saccharine/templates` in a few minutes. This guide covers installation, configuration, ad-hoc rendering, stored versioned templates, and optional Filament registration.

---

## Requirements

* **PHP:** `^8.4`
* **Laravel Framework:** `^13.0`
* **Optional:** `spatie/laravel-data` (for passing typed DTOs directly into `TemplateContext`)
* **Optional:** `filament/filament` (for the built-in admin panel plugin)

---

## 1. Installation

Install the package via Composer:

```bash
composer require saccharine/templates
```

Publish the configuration file and run the database migrations:

```bash
php artisan vendor:publish --tag="templates-config"
php artisan migrate
```

* `templates-config` publishes `config/templates.php`.
* Migrations are loaded automatically by `TemplatesServiceProvider` and create `template_categories`, `templates`, and `template_versions`.

---

## 2. Configuration

The published `config/templates.php` controls the default driver, built-in drivers, and optional ambient context providers:

```php
return [
    'default_driver' => env('TEMPLATES_DEFAULT_DRIVER', 'blade'),

    'drivers' => [
        'blade' => \Saccharine\Templates\Drivers\BladeTemplateDriver::class,
        'markdown' => \Saccharine\Templates\Drivers\MarkdownTemplateDriver::class,
    ],

    'ambient_providers' => [],
];
```

Downstream packages (such as `saccharine/documents`) typically register additional drivers and ambient providers programmatically in their own `ServiceProvider::boot()` method.

---

## 3. Ad-Hoc Hydration (`renderRaw`)

Use `TemplateEngine::renderRaw()` to hydrate a string directly without creating a database record:

```php
use Saccharine\Templates\TemplateEngine;

$engine = app(TemplateEngine::class);

$html = $engine->renderRaw(
    '<h1>Hello {{ $client["name"] }}</h1>',
    ['client' => ['name' => 'Acme Corp']],
    driver: 'blade',
);
```

To compile Blade syntax and convert the result to HTML via Markdown, pass `driver: 'markdown'`:

```php
$html = $engine->renderRaw(
    '# Invoice for {{ $client["name"] }}',
    ['client' => ['name' => 'Acme Corp']],
    driver: 'markdown',
);
```

---

## 4. Creating, Publishing, and Rendering a Stored Template

For versioned templates managed in the database, create a `Template` container and use `TemplateVersionManager` to author and publish versions:

```php
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;

$template = Template::create([
    'name' => 'Welcome Email',
    'key' => 'email.welcome',
    'is_active' => true,
]);

$manager = app(TemplateVersionManager::class);

$draft = $manager->createDraft($template, [
    'driver' => 'blade',
    'content' => '<p>Welcome, {{ $user["name"] }}!</p>',
]);

$manager->publish($draft);

// Render the active published version by machine key
$engine = app(TemplateEngine::class);

$html = $engine->renderByKey('email.welcome', input: [
    'user' => ['name' => 'Ada Lovelace'],
]);
```

---

## 5. Optional Filament Admin Panel

If your host application uses Filament, register `SaccharineTemplatesPlugin` in your Panel Provider:

```php
use Filament\Panel;
use Saccharine\Templates\Filament\SaccharineTemplatesPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(SaccharineTemplatesPlugin::make());
}
```

This registers `TemplateResource` under the **System Utilities** navigation group, automatically adapting its editor field between a syntax-highlighted `CodeEditor` for text-based drivers and a `FileUpload` input for binary asset drivers.

---

## 6. Running the Package Test Suite

If you are contributing to or inspecting the package locally, run the Pest test suite via Orchestra Testbench:

```bash
vendor/bin/pest
```
