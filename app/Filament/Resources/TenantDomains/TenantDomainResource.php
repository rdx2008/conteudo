<?php

namespace App\Filament\Resources\TenantDomains;

use App\Domains\Domains\CustomDomains;
use App\Domains\Platform\Audit;
use App\Enums\DomainStatus;
use App\Enums\DomainType;
use App\Filament\Resources\TenantDomains\Pages\ListTenantDomains;
use App\Models\TenantDomain;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Domínios próprios das profissionais (escopo P8): pedidos de registro,
 * DNS pendente e vencimentos, com cor por proximidade do vencimento.
 */
class TenantDomainResource extends Resource
{
    protected static ?string $model = TenantDomain::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'domínio';

    protected static ?string $pluralModelLabel = 'domínios';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', DomainType::Custom);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = TenantDomain::query()->whereIn('status', [DomainStatus::Requested, DomainStatus::Expiring, DomainStatus::Expired])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('host')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->columns([
                TextColumn::make('host')->label('Domínio')->searchable()->fontFamily('mono'),
                TextColumn::make('tenant.name')->label('Profissional')->searchable(),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('expires_at')
                    ->label('Vence em')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->color(fn (TenantDomain $r): ?string => match (true) {
                        $r->expires_at === null => null,
                        $r->expires_at->isPast() => 'danger',
                        $r->expires_at->lte(now()->addDays(30)) => 'danger',
                        $r->expires_at->lte(now()->addDays(60)) => 'warning',
                        default => 'success',
                    })
                    ->description(fn (TenantDomain $r): ?string => $r->expires_at !== null ? (int) now()->diffInDays($r->expires_at, false).' dias' : null),
                TextColumn::make('last_error')->label('Último problema')->limit(50)->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(DomainStatus::class),
            ])
            ->recordActions([
                Action::make('status')
                    ->label('Mudar situação')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->schema([
                        Select::make('status')->label('Situação')->options(DomainStatus::class)->required(),
                        DatePicker::make('registered_at')->label('Registrado em')->helperText('Base para consultar o vencimento após 11 meses.'),
                    ])
                    ->fillForm(fn (TenantDomain $r): array => ['status' => $r->status, 'registered_at' => $r->registered_at])
                    ->action(function (TenantDomain $r, array $data): void {
                        $before = ['status' => $r->status->value];
                        $r->forceFill([
                            'status' => $data['status'],
                            'registered_at' => isset($data['registered_at']) ? CarbonImmutable::parse((string) $data['registered_at']) : $r->registered_at,
                        ])->save();
                        app(Audit::class)->record('domain.status', $r, $before, ['status' => $r->status->value, 'host' => $r->host]);
                    }),
                Action::make('verify')
                    ->label('Verificar DNS')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (TenantDomain $r): bool => $r->verified_at === null)
                    ->action(function (TenantDomain $r): void {
                        $ok = app(CustomDomains::class)->verify($r);
                        Notification::make()
                            ->title($ok ? 'Domínio verificado.' : (string) $r->last_error)
                            ->color($ok ? 'success' : 'danger')
                            ->send();
                    }),
                Action::make('expiry')
                    ->label('Consultar vencimento')
                    ->icon(Heroicon::OutlinedCalendar)
                    ->visible(fn (TenantDomain $r): bool => $r->verified_at !== null)
                    ->action(fn (TenantDomain $r) => app(CustomDomains::class)->refreshExpiration($r)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenantDomains::route('/'),
        ];
    }
}
