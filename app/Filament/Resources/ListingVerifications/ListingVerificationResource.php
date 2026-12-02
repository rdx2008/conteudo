<?php

namespace App\Filament\Resources\ListingVerifications;

use App\Domains\Growth\Verifications;
use App\Filament\Resources\ListingVerifications\Pages\ListListingVerifications;
use App\Models\ListingVerification;
use App\Support\Tenancy\TenantScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/**
 * Fila de verificação de perfis: a agência vê documento e selfie (por link
 * assinado de 10 minutos), aprova ou recusa. Decidiu, os arquivos somem.
 */
class ListingVerificationResource extends Resource
{
    protected static ?string $model = ListingVerification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'verificação';

    protected static ?string $pluralModelLabel = 'verificações';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = ListingVerification::query()->withoutGlobalScope(TenantScope::class)->where('status', ListingVerification::PENDING)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('listing'))
            ->columns([
                TextColumn::make('listing.title')->label('Anúncio')->searchable(),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (ListingVerification $record): string => $record->statusLabel())
                    ->color(fn (string $state): string => match ($state) {
                        ListingVerification::APPROVED => 'success',
                        ListingVerification::REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('rejection_reason')->label('Motivo')->placeholder('—')->limit(60),
                TextColumn::make('created_at')->label('Enviado')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('reviewed_at')->label('Decidido')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options([
                    ListingVerification::PENDING => 'Em análise',
                    ListingVerification::APPROVED => 'Aprovada',
                    ListingVerification::REJECTED => 'Recusada',
                ])->default(ListingVerification::PENDING),
            ])
            ->recordActions([
                Action::make('files')
                    ->label('Ver documentos')
                    ->icon(Heroicon::OutlinedEye)
                    ->visible(fn (ListingVerification $r): bool => $r->status === ListingVerification::PENDING && $r->document_path !== null)
                    ->modalHeading('Documentos do pedido')
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar')
                    ->modalContent(fn (ListingVerification $r) => view('filament.verification-files', [
                        'document' => URL::temporarySignedRoute('admin.verification.file', now()->addMinutes(10), ['verification' => $r->id, 'kind' => 'documento']),
                        'selfie' => URL::temporarySignedRoute('admin.verification.file', now()->addMinutes(10), ['verification' => $r->id, 'kind' => 'selfie']),
                    ])),
                Action::make('approve')
                    ->label('Aprovar')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (ListingVerification $r): bool => $r->status === ListingVerification::PENDING)
                    ->requiresConfirmation()
                    ->modalDescription('O anúncio ganha o selo de verificada e os documentos são apagados.')
                    ->action(fn (ListingVerification $r) => app(Verifications::class)->approve($r)),
                Action::make('reject')
                    ->label('Recusar')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (ListingVerification $r): bool => $r->status === ListingVerification::PENDING)
                    ->schema([Textarea::make('reason')->label('Motivo (a profissional vê)')->required()->maxLength(255)])
                    ->action(fn (ListingVerification $r, array $data) => app(Verifications::class)->reject($r, (string) $data['reason'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListingVerifications::route('/'),
        ];
    }
}
