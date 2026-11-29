<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Profissional')
                    ->description(fn (Tenant $record): string => $record->slug.'.'.config('platform.domain'))
                    ->searchable(['name', 'slug'])
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('plan.name')
                    ->label('Plano')
                    ->placeholder('Sem plano'),
                TextColumn::make('owner.email')
                    ->label('Dona da conta')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Cadastrada em')
                    ->dateTime('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(TenantStatus::class),
                SelectFilter::make('plan_id')->label('Plano')->relationship('plan', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
        // Sem exclusão: cancelamento e anonimização entram na Fase 3, com auditoria.
    }
}
