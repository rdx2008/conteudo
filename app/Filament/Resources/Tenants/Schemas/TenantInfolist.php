<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\Module;
use App\Models\Tenant;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TenantInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Profissional')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')->label('Nome do negócio'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('plan.name')->label('Plano')->placeholder('Sem plano'),
                        TextEntry::make('owner.email')->label('Dona da conta')->placeholder('-'),
                        TextEntry::make('site')
                            ->label('Site')
                            ->state(fn (Tenant $record): string => $record->url('/'))
                            ->url(fn (Tenant $record): string => $record->url('/'), shouldOpenInNewTab: true),
                        TextEntry::make('timezone')->label('Fuso horário'),
                        TextEntry::make('created_at')->label('Cadastrada em')->dateTime('d/m/Y H:i'),
                    ]),

                Section::make('Domínios')
                    ->schema([
                        TextEntry::make('domains.host')
                            ->label('Hosts')
                            ->listWithLineBreaks()
                            ->placeholder('Nenhum'),
                    ]),

                Section::make('Módulos contratados')
                    ->schema([
                        TextEntry::make('modules')
                            ->label('')
                            ->state(fn (Tenant $record): array => array_map(
                                fn (Module $module): string => $module->label(),
                                $record->contractedModules(),
                            ))
                            ->badge(),
                    ]),
            ]);
    }
}
