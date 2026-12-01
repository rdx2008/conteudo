<?php

namespace App\Filament\Resources\Coupons;

use App\Enums\CouponType;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Filament\Resources\Coupons\Pages\ListCoupons;
use App\Models\Coupon;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Cupons de cadastro (escopo P5). Sem exclusão: cupom usado fica no
 * histórico das profissionais; para encerrar, desative.
 */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?string $modelLabel = 'cupom';

    protected static ?string $pluralModelLabel = 'cupons';

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cupom')
                ->columns(2)
                ->schema([
                    TextInput::make('code')
                        ->label('Código')
                        ->required()
                        ->maxLength(40)
                        ->alphaDash()
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule)
                        ->dehydrateStateUsing(fn (?string $state): string => mb_strtoupper(trim((string) $state))),

                    Select::make('type')
                        ->label('Tipo')
                        ->options(CouponType::class)
                        ->required()
                        ->live(),

                    TextInput::make('value')
                        ->label(fn (Get $get): string => match ($get('type')) {
                            CouponType::Percent->value, CouponType::Percent => 'Desconto (%)',
                            CouponType::Trial->value, CouponType::Trial => 'Dias grátis',
                            default => 'Desconto (R$)',
                        })
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        // Valor fixo editado em reais e guardado em centavos.
                        ->formatStateUsing(fn ($state, Get $get) => in_array($get('type'), [CouponType::Fixed, CouponType::Fixed->value], true)
                            ? number_format(((int) $state) / 100, 2, '.', '')
                            : $state)
                        ->dehydrateStateUsing(fn ($state, Get $get): int => in_array($get('type'), [CouponType::Fixed, CouponType::Fixed->value], true)
                            ? (int) round(((float) $state) * 100)
                            : (int) $state),

                    TextInput::make('max_uses')
                        ->label('Limite de usos')
                        ->helperText('Em branco: sem limite.')
                        ->numeric()
                        ->minValue(1),

                    DatePicker::make('valid_until')
                        ->label('Válido até'),

                    Toggle::make('is_active')
                        ->label('Ativo')
                        ->default(true),

                    TextInput::make('restricted_email')
                        ->label('Só para o e-mail')
                        ->helperText('Cupom de transição: só este e-mail consegue usar. Em branco: qualquer cadastro.')
                        ->email()
                        ->maxLength(255),

                    TextInput::make('note')
                        ->label('Observação')
                        ->maxLength(250),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->fontFamily('mono'),
                TextColumn::make('description')
                    ->label('Benefício')
                    ->state(fn (Coupon $record): string => $record->describe()),
                TextColumn::make('used_count')
                    ->label('Usos')
                    ->formatStateUsing(fn (Coupon $record): string => $record->used_count.($record->max_uses !== null ? ' / '.$record->max_uses : '')),
                TextColumn::make('restricted_email')->label('Exclusivo de')->placeholder('Qualquer cadastro')->toggleable(),
                TextColumn::make('valid_until')->label('Válido até')->date('d/m/Y')->placeholder('Sem prazo'),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCoupons::route('/'),
            'create' => CreateCoupon::route('/create'),
            'edit' => EditCoupon::route('/{record}/edit'),
        ];
    }
}
