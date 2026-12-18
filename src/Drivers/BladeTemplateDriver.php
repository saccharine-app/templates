<?php

namespace Saccharine\Templates\Drivers;

use Illuminate\Support\Facades\Blade;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;

class BladeTemplateDriver implements TemplateDriverInterface
{
    public function key(): string
    {
        return 'blade';
    }

    public function label(): string
    {
        return 'Blade / HTML';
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
        return Blade::render($source, $context->toArray());
    }
}