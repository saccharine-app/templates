<?php

namespace Saccharine\Templates\Drivers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;

class MarkdownTemplateDriver implements TemplateDriverInterface
{
    public function key(): string
    {
        return 'markdown';
    }

    public function label(): string
    {
        return 'Markdown (with Blade)';
    }

    public function isTextBased(): bool
    {
        return true;
    }

    public function render(TemplateVersion $version, TemplateContext $context): string
    {
        return $this->renderRaw((string) $version->content, $context);
    }

    public function renderRaw(string $source, TemplateContext $context): string
    {
        $compiled = Blade::render($source, $context->toArray());

        return Str::markdown($compiled);
    }
}