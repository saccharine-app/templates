<?php

namespace Saccharine\Templates\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Saccharine\Templates\Filament\Resources\TemplateResource;

class SaccharineTemplatesPlugin implements Plugin
{
    public function getId(): string
    {
        return 'saccharine-templates';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            TemplateResource::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public static function make(): static
    {
        return app(static::class);
    }
}