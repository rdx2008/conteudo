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
            ->modifyQueryUsing(fn ($query) => $query->with(['plan', 'owner', 'paymentSettings']))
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
                // Alerta de chave revogada (escopo T9): a profissional não
                // consegue cobrar até reconectar.
                TextColumn::make('asaas')
                    ->label('Asaas')
                    ->state(fn (Tenant $record): string => match (true) {
                        $record->paymentSettings?->last_error_at !== null => 'Chave recusada',
                        $record->paymentSettings?->isConnected() === true => $record->paymentSettings->environment?->value === 'production' ? 'Produção' : 'Sandbox',
                        default => 'Não conectada',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Chave recusada' => 'danger',
                        'Produção' => 'success',
                        'Sandbox' => 'warning',
                        default => 'gray',
                    })
                    ->tooltip(fn (Tenant $record): ?string => $record->paymentSettings?->last_error),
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
