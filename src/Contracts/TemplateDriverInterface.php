<?php

namespace Saccharine\Templates\Contracts;

use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;

interface TemplateDriverInterface
{
    /**
     * Unique driver identifier stored on template_versions.driver (e.g., 'blade', 'fillable_pdf').
     */
    public function key(): string;

    /**
     * Human-readable label for UIs.
     */
    public function label(): string;

    /**
     * Whether this driver stores its template as a text string in `content`
     * (true) or as a file artifact in `asset_path` (false).
     */
    public function isTextBased(): bool;

    /**
     * Hydrate a stored TemplateVersion with the resolved context.
     * Returns raw string content (HTML, Markdown, plain text, or binary bytes).
     */
    public function render(TemplateVersion $version, TemplateContext $context): string;

    /**
     * Hydrate an ad-hoc string or asset directly without a database record.
     */
    public function renderRaw(string $source, TemplateContext $context): string;
}