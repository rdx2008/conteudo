<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Domains\Platform\AddOns;
use App\Domains\Platform\Billing\PlatformBilling;
use App\Domains\Platform\Impersonation;
use App\Domains\Platform\TenantLifecycle;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Livewire\Component;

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
                ActionGroup::make([
                    // Entrar como: link de uso único, gravado na auditoria.
                    Action::make('impersonate')
                        ->label('Entrar como')
                        ->icon(Heroicon::OutlinedArrowRightEndOnRectangle)
                        ->visible(fn (Tenant $record): bool => $record->owner_user_id !== null && $record->anonymized_at === null)
                        ->requiresConfirmation()
                        ->modalDescription('Abre o painel da profissional como se fosse ela. A entrada fica registrada na auditoria e o painel mostra um aviso.')
                        ->action(function (Tenant $record, Component $livewire): void {
                            $admin = auth()->user();
                            abort_unless($admin instanceof User, 403);
                            $livewire->redirect(app(Impersonation::class)->link($admin, $record));
                        }),
                    // Fatura do ciclo atual (vence no próximo vencimento, ou hoje).
                    Action::make('invoice')
                        ->label('Gerar cobrança agora')
                        ->icon(Heroicon::OutlinedDocumentPlus)
                        ->visible(fn (Tenant $record): bool => $record->status !== TenantStatus::Canceled)
                        ->requiresConfirmation()
                        ->action(function (Tenant $record): void {
                            $due = $record->next_charge_date ?? CarbonImmutable::today((string) config('platform.default_timezone'));
                            $invoice = app(PlatformBilling::class)->invoiceFor($record, $due);
                            Notification::make()
                                ->title('Fatura '.$invoice->number)
                                ->body('Link de pagamento: '.$invoice->payUrl())
                                ->success()
                                ->persistent()
                                ->send();
                        }),
                    // Domínio próprio sem cobrança (parceria, compensação), até retirar.
                    Action::make('domain_courtesy')
                        ->label(fn (Tenant $record): string => app(AddOns::class)->hasCourtesy($record) ? 'Retirar domínio de cortesia' : 'Dar domínio próprio (cortesia)')
                        ->icon(Heroicon::OutlinedGlobeAlt)
                        ->visible(fn (Tenant $record): bool => $record->status !== TenantStatus::Canceled)
                        ->requiresConfirmation()
                        ->modalDescription(fn (Tenant $record): string => app(AddOns::class)->hasCourtesy($record)
                            ? 'O domínio próprio dela deixa de abrir, a não ser que o plano inclua ou ela contrate.'
                            : 'Libera o domínio próprio dela sem cobrança, até você retirar.')
                        ->action(function (Tenant $record): void {
                            $addons = app(AddOns::class);
                            $addons->hasCourtesy($record) ? $addons->revokeCourtesy($record) : $addons->grantCourtesy($record);
                        }),
                    Action::make('suspend')
                        ->label('Suspender')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('danger')
                        ->visible(fn (Tenant $record): bool => in_array($record->status, [TenantStatus::Active, TenantStatus::Overdue], true))
                        ->requiresConfirmation()
                        ->modalDescription('Os módulos e o site público saem do ar. O painel continua acessível para ela pagar.')
                        ->action(fn (Tenant $record) => app(TenantLifecycle::class)->suspend($record, 'Suspensão manual pelo admin')),
                    Action::make('reactivate')
                        ->label('Reativar')
                        ->icon(Heroicon::OutlinedPlayCircle)
                        ->color('success')
                        ->visible(fn (Tenant $record): bool => in_array($record->status, [TenantStatus::Pending, TenantStatus::Overdue, TenantStatus::Suspended], true))
                        ->requiresConfirmation()
                        ->modalDescription('Libera os módulos sem pagamento. As faturas em aberto continuam em aberto.')
                        ->action(fn (Tenant $record) => app(TenantLifecycle::class)->activate($record, 'Reativação manual pelo admin')),
                ]),
            ]);
        // Sem exclusão: o cancelamento anonimiza após 90 dias (privacy:retention), com auditoria.
    }
}
