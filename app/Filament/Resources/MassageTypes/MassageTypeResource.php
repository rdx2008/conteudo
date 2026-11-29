<?php

namespace App\Filament\Resources\MassageTypes;

use App\Filament\Resources\MassageTypes\Pages\ManageMassageTypes;
use App\Models\MassageType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** Tipos de massagem do filtro do diretório (escopo P9). */
class MassageTypeResource extends Resource
{
    protected static ?string $model = MassageType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'tipo de massagem';

    protected static ?string $pluralModelLabel = 'tipos de massagem';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nome')
                ->required()
                ->maxLength(80)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (?string $state, callable $set) => $set('slug', Str::slug((string) $state))),
            TextInput::make('slug')->label('Endereço no filtro')->required()->maxLength(90)->alphaDash()->unique(ignoreRecord: true),
            TextInput::make('sort_order')->label('Ordem')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                TextColumn::make('slug')->label('Endereço')->fontFamily('mono'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMassageTypes::route('/'),
        ];
    }
}
