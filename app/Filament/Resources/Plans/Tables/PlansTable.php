<?php

namespace App\Filament\Resources\Plans\Tables;

use App\Enums\Module;
use App\Models\Plan;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('Plano')
                    ->searchable(),
                TextColumn::make('monthly_price_cents')
                    ->label('Mensalidade')
                    ->formatStateUsing(fn (int $state): string => 'R$ '.number_format($state / 100, 2, ',', '.'))
                    ->sortable(),
                TextColumn::make('modules')
                    ->label('Módulos')
                    ->state(fn (Plan $record): array => array_map(fn (Module $m): string => $m->label(), $record->modules()))
                    ->badge(),
                TextColumn::make('tenants_count')
                    ->label('Profissionais')
                    ->counts('tenants')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Ativo')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
