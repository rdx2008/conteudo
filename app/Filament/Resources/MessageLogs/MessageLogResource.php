<?php

namespace App\Filament\Resources\MessageLogs;

use App\Domains\Messaging\Templates;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Filament\Resources\MessageLogs\Pages\ListMessageLogs;
use App\Models\MessageLog;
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
 * Log de todas as mensagens, da agência e das profissionais (escopo T14
 * e P12). Só leitura.
 */
class MessageLogResource extends Resource
{
    protected static ?string $model = MessageLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Comunicação';

    protected static ?string $modelLabel = 'mensagem';

    protected static ?string $pluralModelLabel = 'mensagens';

    protected static ?int $navigationSort = 2;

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
                TextColumn::make('tenant.name')->label('Profissional')->placeholder('Agência')->searchable(),
                TextColumn::make('event')
                    ->label('Mensagem')
                    ->formatStateUsing(fn (string $state): string => Templates::CATALOG[$state]['label'] ?? $state),
                TextColumn::make('channel')->label('Canal')->badge(),
                TextColumn::make('recipient')->label('Para')->searchable(),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('error')->label('Erro')->limit(60)->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(MessageStatus::class),
                SelectFilter::make('channel')->label('Canal')->options(MessageChannel::class),
                SelectFilter::make('tenant_id')->label('Profissional')->relationship('tenant', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Ver texto')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading(fn (MessageLog $record): string => (string) ($record->subject_line ?: 'Mensagem'))
                    ->modalDescription(fn (MessageLog $record): string => $record->body.($record->error ? "\n\nErro: ".$record->error : ''))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageLogs::route('/'),
        ];
    }
}
