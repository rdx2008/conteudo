<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Enums\Module;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlanForm
{
    public static function configure(Schema $schema): Schema
    {
        $descriptions = [];

        foreach (Module::cases() as $module) {
            $descriptions[$module->value] = $module->description().($module->isBase() ? ' Sempre incluído.' : '');
        }

        return $schema
            ->components([
                Section::make('Plano')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(100),

                        // Guardado em centavos, editado em reais.
                        TextInput::make('monthly_price_cents')
                            ->label('Mensalidade')
                            ->prefix('R$')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->required()
                            ->formatStateUsing(fn ($state): string => number_format(((int) $state) / 100, 2, '.', ''))
                            ->dehydrateStateUsing(fn ($state): int => (int) round(((float) $state) * 100)),

                        // null: não oferecido · 0: incluso · valor: cobrado por mês junto com a mensalidade.
                        TextInput::make('custom_domain_cents')
                            ->label('Domínio próprio (por mês)')
                            ->prefix('R$')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->helperText('Em branco: não oferecido neste plano. 0: incluso. Valor: cobrado por mês, somado à mensalidade.')
                            ->formatStateUsing(fn ($state): ?string => $state === null || $state === '' ? null : number_format(((int) $state) / 100, 2, '.', ''))
                            ->dehydrateStateUsing(fn ($state): ?int => $state === null || $state === '' ? null : (int) round(((float) $state) * 100)),

                        Textarea::make('description')
                            ->label('Descrição')
                            ->rows(2)
                            ->columnSpanFull(),

                        TextInput::make('default_billing_day')
                            ->label('Dia de cobrança padrão')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(28)
                            ->default(5)
                            ->required(),

                        TextInput::make('sort_order')
                            ->label('Ordem de exibição')
                            ->numeric()
                            ->default(0)
                            ->required(),

                        TextInput::make('site_template_key')
                            ->label('Template de site padrão')
                            ->helperText('Usado na Fase 7.')
                            ->maxLength(60),

                        Toggle::make('is_active')
                            ->label('Disponível para novas assinaturas')
                            ->default(true),
                    ]),

                Section::make('Módulos incluídos')
                    ->description('Mudar esta lista atualiza na hora todas as profissionais do plano.')
                    ->schema([
                        CheckboxList::make('module_list')
                            ->label('')
                            ->options(Module::options())
                            ->descriptions($descriptions)
                            ->default(array_map(fn (Module $m): string => $m->value, Module::base()))
                            ->columns(2),
                    ]),
            ]);
    }
}
