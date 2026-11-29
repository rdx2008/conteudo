<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\TenantStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Profissional')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome do negócio')
                            ->required()
                            ->maxLength(190),

                        TextInput::make('slug')
                            ->label('Endereço')
                            ->helperText('Vira o subdomínio. Deixe vazio para gerar pelo nome.')
                            ->prefix('https://')
                            ->suffix('.'.config('platform.domain'))
                            ->alphaDash()
                            ->maxLength(40)
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit'),

                        Select::make('owner_user_id')
                            ->label('Dona da conta')
                            ->relationship('owner', 'email')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabledOn('edit')
                            ->createOptionForm([
                                TextInput::make('name')->label('Nome')->required(),
                                TextInput::make('email')->label('E-mail')->email()->required()->unique('users', 'email'),
                                TextInput::make('password')->label('Senha inicial')->password()->revealable()->required()->minLength(10),
                            ]),

                        Select::make('plan_id')
                            ->label('Plano')
                            ->relationship('plan', 'name', fn ($query) => $query->where('is_active', true)->orderBy('sort_order'))
                            ->preload()
                            ->required(),

                        Select::make('status')
                            ->label('Status')
                            ->options(TenantStatus::class)
                            ->default(TenantStatus::Pending)
                            ->required(),

                        Select::make('timezone')
                            ->label('Fuso horário')
                            ->options(fn (): array => collect(timezone_identifiers_list())
                                ->filter(fn (string $tz): bool => str_starts_with($tz, 'America/'))
                                ->mapWithKeys(fn (string $tz): array => [$tz => $tz])
                                ->all())
                            ->default(config('platform.default_timezone'))
                            ->searchable()
                            ->required(),
                    ]),
            ]);
    }
}
