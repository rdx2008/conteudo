<?php

namespace App\Filament\Resources\DirectoryListings;

use App\Domains\Directory\DirectoryListings;
use App\Domains\Growth\Boosts;
use App\Enums\ListingStatus;
use App\Filament\Resources\DirectoryListings\Pages\ListDirectoryListings;
use App\Models\DirectoryListing;
use App\Support\Tenancy\TenantScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Moderação dos anúncios do diretório (escopo P9). A profissional edita o
 * anúncio no painel dela; aqui a agência aprova, recusa ou oculta.
 */
class DirectoryListingResource extends Resource
{
    protected static ?string $model = DirectoryListing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'anúncio';

    protected static ?string $pluralModelLabel = 'anúncios';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    /** Admin enxerga todos os tenants. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = DirectoryListing::query()->withoutGlobalScope(TenantScope::class)->where('status', ListingStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['tenant', 'city', 'neighborhood']))
            ->columns([
                ImageColumn::make('cover_path')->label('Capa')->disk('public')->height(56),
                TextColumn::make('title')->label('Título')->searchable()->description(fn (DirectoryListing $r): string => $r->tenant->name),
                TextColumn::make('location')->label('Local')->state(fn (DirectoryListing $r): string => $r->location()),
                TextColumn::make('status')->label('Situação')->badge(),
                IconColumn::make('verified_at')->label('Verificada')->boolean()->state(fn (DirectoryListing $r): bool => $r->isVerified()),
                TextColumn::make('boosted_until')->label('Destaque até')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                IconColumn::make('auto_hidden')->label('Oculto (suspensão)')->boolean(),
                TextColumn::make('views')->label('Visitas')->numeric()->sortable(),
                TextColumn::make('booking_clicks')->label('Agendar')->numeric()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(ListingStatus::class),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Aprovar')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (DirectoryListing $r): bool => $r->status !== ListingStatus::Published)
                    ->requiresConfirmation()
                    ->action(fn (DirectoryListing $r) => app(DirectoryListings::class)->approve($r)),
                Action::make('reject')
                    ->label('Recusar')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (DirectoryListing $r): bool => in_array($r->status, [ListingStatus::Pending, ListingStatus::Published], true))
                    ->schema([Textarea::make('reason')->label('Motivo (a profissional vê)')->required()->maxLength(255)])
                    ->action(fn (DirectoryListing $r, array $data) => app(DirectoryListings::class)->reject($r, (string) $data['reason'])),
                // Cortesia: destaque sem cobrança (parceria, compensação).
                Action::make('courtesy')
                    ->label('Dar destaque')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->color('warning')
                    ->visible(fn (DirectoryListing $r): bool => $r->status === ListingStatus::Published)
                    ->schema([TextInput::make('days')->label('Dias de destaque')->numeric()->required()->minValue(1)->maxValue(365)->default(7)])
                    ->action(fn (DirectoryListing $r, array $data) => app(Boosts::class)->grantCourtesy($r, (int) $data['days'])),
                // Selo "verificada": a agência confere documento e fotos fora do sistema.
                Action::make('verify')
                    ->label(fn (DirectoryListing $r): string => $r->isVerified() ? 'Tirar selo' : 'Verificar')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color(fn (DirectoryListing $r): string => $r->isVerified() ? 'gray' : 'info')
                    ->requiresConfirmation()
                    ->modalDescription(fn (DirectoryListing $r): string => $r->isVerified()
                        ? 'O selo de verificada sai do anúncio.'
                        : 'Confirme que a identidade e as fotos foram conferidas. O anúncio ganha o selo de verificada.')
                    ->action(fn (DirectoryListing $r) => app(DirectoryListings::class)->setVerified($r, ! $r->isVerified())),
                Action::make('open')
                    ->label('Ver')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (DirectoryListing $r): string => 'https://'.config('platform.hosts.directory').'/anuncio/'.$r->slug, shouldOpenInNewTab: true)
                    ->visible(fn (DirectoryListing $r): bool => $r->status === ListingStatus::Published),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDirectoryListings::route('/'),
        ];
    }
}
