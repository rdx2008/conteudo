<?php

namespace App\Filament\Resources\DirectoryReviews;

use App\Domains\Directory\DirectoryReviews;
use App\Filament\Resources\DirectoryReviews\Pages\ListDirectoryReviews;
use App\Models\DirectoryReview;
use App\Support\Tenancy\TenantScope;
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
 * Moderação das avaliações do diretório: só aparecem no perfil depois de
 * aprovadas aqui.
 */
class DirectoryReviewResource extends Resource
{
    protected static ?string $model = DirectoryReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Presença online';

    protected static ?string $modelLabel = 'avaliação';

    protected static ?string $pluralModelLabel = 'avaliações';

    protected static ?int $navigationSort = 2;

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
        $pending = DirectoryReview::query()->withoutGlobalScope(TenantScope::class)->where('status', DirectoryReview::PENDING)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('listing'))
            ->columns([
                TextColumn::make('listing.title')->label('Anúncio')->searchable(),
                TextColumn::make('author_name')->label('Cliente'),
                TextColumn::make('rating')->label('Nota')->formatStateUsing(fn (int $state): string => str_repeat('★', $state).str_repeat('☆', 5 - $state)),
                TextColumn::make('comment')->label('Comentário')->wrap()->limit(160)->placeholder('Sem comentário'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (DirectoryReview $record): string => $record->statusLabel())
                    ->color(fn (string $state): string => match ($state) {
                        DirectoryReview::APPROVED => 'success',
                        DirectoryReview::REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')->label('Enviada')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options([
                    DirectoryReview::PENDING => 'Aguardando',
                    DirectoryReview::APPROVED => 'Publicada',
                    DirectoryReview::REJECTED => 'Recusada',
                ])->default(DirectoryReview::PENDING),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Publicar')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (DirectoryReview $r): bool => $r->status !== DirectoryReview::APPROVED)
                    ->action(fn (DirectoryReview $r) => app(DirectoryReviews::class)->approve($r)),
                Action::make('reject')
                    ->label('Recusar')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (DirectoryReview $r): bool => $r->status !== DirectoryReview::REJECTED)
                    ->requiresConfirmation()
                    ->action(fn (DirectoryReview $r) => app(DirectoryReviews::class)->reject($r)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDirectoryReviews::route('/'),
        ];
    }
}
