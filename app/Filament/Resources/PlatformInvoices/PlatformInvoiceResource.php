<?php

namespace App\Filament\Resources\PlatformInvoices;

use App\Domains\Platform\Billing\PlatformBilling;
use App\Enums\InvoiceStatus;
use App\Filament\Resources\PlatformInvoices\Pages\ListPlatformInvoices;
use App\Models\PlatformInvoice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Faturas da mensalidade (escopo P4 e P12). Só leitura e ações: as
 * faturas nascem pela rotina diária, pelo cadastro ou por "gerar cobrança".
 */
class PlatformInvoiceResource extends Resource
{
    protected static ?string $model = PlatformInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Profissionais';

    protected static ?string $modelLabel = 'fatura';

    protected static ?string $pluralModelLabel = 'faturas';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->columns([
                TextColumn::make('number')->label('Fatura')->searchable()->fontFamily('mono'),
                TextColumn::make('tenant.name')->label('Profissional')->searchable(),
                TextColumn::make('due_date')->label('Vencimento')->date('d/m/Y')->sortable(),
                TextColumn::make('total_cents')
                    ->label('Valor')
                    ->formatStateUsing(fn (int $state): string => 'R$ '.number_format($state / 100, 2, ',', '.'))
                    ->sortable(),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('paid_at')->label('Paga em')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(InvoiceStatus::class),
            ])
            ->recordActions([
                Action::make('link')
                    ->label('Link de pagamento')
                    ->icon(Heroicon::OutlinedLink)
                    ->visible(fn (PlatformInvoice $record): bool => $record->status->isPayable())
                    ->modalHeading('Link de pagamento')
                    ->modalDescription(fn (PlatformInvoice $record): string => $record->payUrl())
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
                Action::make('markPaid')
                    ->label('Marcar como paga')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (PlatformInvoice $record): bool => $record->status->isPayable())
                    ->requiresConfirmation()
                    ->modalDescription('Use quando o pagamento foi feito por fora do Asaas. A profissional é reativada se não tiver outra fatura vencida.')
                    ->action(function (PlatformInvoice $record): void {
                        app(PlatformBilling::class)->markPaid($record, reason: 'Baixa manual pelo admin');
                        Notification::make()->title('Fatura marcada como paga.')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlatformInvoices::route('/'),
        ];
    }
}
