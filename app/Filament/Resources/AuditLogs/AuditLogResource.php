<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Trilha de auditoria (escopo: admin e LGPD). Só leitura: ninguém edita
 * nem apaga um registro de auditoria pelo painel.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Plataforma';

    protected static ?string $modelLabel = 'registro de auditoria';

    protected static ?string $pluralModelLabel = 'auditoria';

    protected static ?int $navigationSort = 90;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->columns([
                TextColumn::make('created_at')->label('Quando')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('actor_label')->label('Quem')->searchable()->placeholder('—'),
                TextColumn::make('tenant.name')->label('Profissional')->placeholder('—')->searchable(),
                TextColumn::make('action')->label('Ação')->formatStateUsing(fn (string $state, AuditLog $record): string => $record->actionLabel())->badge(),
                TextColumn::make('entity_type')
                    ->label('Registro')
                    ->formatStateUsing(fn (?string $state, AuditLog $record): string => $state === null ? '—' : $state.' #'.$record->entity_id)
                    ->toggleable(),
                TextColumn::make('ip')->label('IP')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->label('Ação')->options(fn (): array => AuditLog::query()
                    ->distinct()
                    ->orderBy('action')
                    ->pluck('action')
                    ->mapWithKeys(fn (string $a): array => [$a => (new AuditLog(['action' => $a]))->actionLabel()])
                    ->all()),
                SelectFilter::make('tenant_id')->label('Profissional')->relationship('tenant', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Detalhes')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading(fn (AuditLog $record): string => $record->actionLabel())
                    ->modalDescription(fn (AuditLog $record): string => 'Antes: '.json_encode($record->before ?? [], JSON_UNESCAPED_UNICODE)
                        ."\nDepois: ".json_encode($record->after ?? [], JSON_UNESCAPED_UNICODE))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }
}
