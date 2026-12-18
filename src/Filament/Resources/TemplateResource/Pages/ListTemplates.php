<?php

namespace Saccharine\Templates\Filament\Resources\TemplateResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Saccharine\Templates\Filament\Resources\TemplateResource;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}