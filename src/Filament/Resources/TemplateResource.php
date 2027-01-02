<?php

namespace Saccharine\Templates\Filament\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\CodeEditor\Enums\Language;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Saccharine\Templates\Contracts\AcceptsUploadedAssetsInterface;
use Saccharine\Templates\Filament\Resources\TemplateResource\Pages;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateCategory;
use Saccharine\Templates\Support\TemplateAuthorizer;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateResource extends Resource
{
    protected static ?string $model = Template::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-duplicate';
    protected static \UnitEnum|string|null $navigationGroup = 'System Utilities';
    protected static ?string $navigationLabel = 'Templates';

    public static function form(Schema $schema): Schema
    {
        $registry = app(TemplateDriverRegistry::class);

        return $schema
            ->components([
                Section::make('Template Details')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('key')
                            ->label('Machine Key')
                            ->helperText('Optional unique identifier for programmatic/BPMN lookups (e.g. order.invoice).')
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),

                        Forms\Components\Select::make('template_category_id')
                            ->label('Category')
                            ->options(fn () => TemplateCategory::pluck('name', 'id'))
                            ->searchable()
                            ->nullable(),

                        Forms\Components\TagsInput::make('tags')
                            ->nullable(),

                        Forms\Components\Toggle::make('is_active')
                            ->label('Is Active')
                            ->default(true),
                    ]),

                Section::make('Versions')
                    ->schema([
                        Forms\Components\Repeater::make('versions')
                            ->relationship()
                            ->orderColumn('version_number')
                            ->collapsible()
                            ->itemLabel(fn (array $state): string => sprintf(
                                'v%s — %s (%s)',
                                $state['version_number'] ?? '?',
                                $state['status'] ?? 'draft',
                                $state['driver'] ?? 'blade',
                            ))
                            ->schema([
                                Forms\Components\TextInput::make('version_number')
                                    ->numeric()
                                    ->required()
                                    ->default(1),

                                Forms\Components\Select::make('status')
                                    ->options([
                                        'draft' => 'Draft',
                                        'published' => 'Published',
                                        'archived' => 'Archived',
                                    ])
                                    ->default('draft')
                                    ->required(),

                                Forms\Components\Select::make('driver')
                                    ->options(function () use ($registry): array {
                                        $options = $registry->options();
                                        $authorizer = app(TemplateAuthorizer::class);

                                        if (! $authorizer->isEnforced() || $authorizer->canManageCodeDriver()) {
                                            return $options;
                                        }

                                        return array_filter(
                                            $options,
                                            fn (string $label, string $key): bool => ! $authorizer->isCodeDriver($key),
                                            ARRAY_FILTER_USE_BOTH,
                                        );
                                    })
                                    ->default(config('templates.default_driver', 'blade'))
                                    ->required()
                                    ->live(),

                                Forms\Components\TextInput::make('resolver_class')
                                    ->label('Context Resolver Class')
                                    ->placeholder('App\\Resolvers\\OrderContextResolver')
                                    ->nullable(),

                                Forms\Components\DateTimePicker::make('effective_from')
                                    ->nullable(),

                                Forms\Components\DateTimePicker::make('effective_until')
                                    ->nullable(),

                                CodeEditor::make('content')
                                    ->label('Template Content')
                                    ->visible(fn (Get $get) => $get('driver') && $registry->has($get('driver')) && $registry->get($get('driver'))->isTextBased())
                                    ->language(fn (Get $get) => $get('driver') === 'markdown' ? Language::Markdown : Language::Html)
                                    ->columnSpanFull(),

                                Forms\Components\FileUpload::make('asset_path')
                                    ->label('Template Asset File')
                                    ->directory('templates')
                                    ->acceptedFileTypes(function (Get $get) use ($registry): array {
                                        $driverKey = $get('driver');

                                        if ($driverKey && $registry->has($driverKey)) {
                                            $driver = $registry->get($driverKey);

                                            if ($driver instanceof AcceptsUploadedAssetsInterface) {
                                                return $driver->acceptedMimeTypes();
                                            }
                                        }

                                        return ['application/pdf'];
                                    })
                                    ->maxSize(10240)
                                    ->visible(fn (Get $get) => $get('driver') && $registry->has($get('driver')) && ! $registry->get($get('driver'))->isTextBased())
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),
                    ]),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('key')
                    ->badge()
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('category.name')
                    ->label('Category')
                    ->sortable(),

                Tables\Columns\TextColumn::make('versions_count')
                    ->counts('versions')
                    ->label('Versions'),

                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTemplates::route('/'),
            'create' => Pages\CreateTemplate::route('/create'),
            'edit' => Pages\EditTemplate::route('/{record}/edit'),
        ];
    }
}