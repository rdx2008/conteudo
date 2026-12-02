<?php

namespace App\Filament\Resources\BoostPlans;

use App\Filament\Resources\BoostPlans\Pages\ManageBoostPlans;
use App\Models\BoostPlan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Planos de destaque do diretório: nome, duração e preço. Sem exclusão:
 * destaque já vendido aponta para o plano; para encerrar, desative.
 */
class BoostPlanResource extends Resource
{
    protected static ?string $model = BoostPlan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'plano de destaque';

    protected static ?string $pluralModelLabel = 'planos de destaque';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(60),
            TextInput::make('days')->label('Duração (dias)')->numeric()->required()->minValue(1)->maxValue(365),
            TextInput::make('price_cents')
                ->label('Preço (R$)')
                ->numeric()
                ->required()
                ->minValue(1)
                ->formatStateUsing(fn ($state) => $state === null ? null : number_format(((int) $state) / 100, 2, '.', ''))
                ->dehydrateStateUsing(fn ($state): int => (int) round(((float) $state) * 100)),
            TextInput::make('sort_order')->label('Ordem')->numeric()->default(0),
            Toggle::make('is_active')->label('Ativo')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                TextColumn::make('days')->label('Dias'),
                TextColumn::make('price_cents')->label('Preço')->formatStateUsing(fn (int $state): string => 'R$ '.number_format($state / 100, 2, ',', '.')),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBoostPlans::route('/'),
        ];
    }
}
