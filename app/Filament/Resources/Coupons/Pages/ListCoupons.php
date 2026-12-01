<?php

namespace App\Filament\Resources\Coupons\Pages;

use App\Domains\Platform\TransitionCoupon;
use App\Enums\CouponType;
use App\Filament\Resources\Coupons\CouponResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCoupons extends ListRecords
{
    protected static string $resource = CouponResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Escopo, seção 14: profissional que já era cliente no WordPress.
            Action::make('transition')
                ->label('Cupom de transição')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->modalHeading('Cupom de transição')
                ->modalDescription('Uso único, só para o e-mail informado. Envie o código para a profissional fazer o cadastro novo.')
                ->schema([
                    TextInput::make('email')
                        ->label('E-mail da profissional')
                        ->email()
                        ->required(),
                    TextInput::make('note')
                        ->label('Nome ou observação')
                        ->maxLength(250),
                    Select::make('type')
                        ->label('Benefício')
                        ->options([
                            CouponType::Trial->value => 'Dias grátis',
                            CouponType::Percent->value => 'Desconto % na 1ª mensalidade',
                        ])
                        ->default(CouponType::Trial->value)
                        ->required(),
                    TextInput::make('value')
                        ->label('Dias ou %')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(365)
                        ->default(30)
                        ->required(),
                    TextInput::make('valid_days')
                        ->label('Validade do cupom (dias)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(365)
                        ->default(60)
                        ->required(),
                ])
                ->action(function (array $data, TransitionCoupon $coupons): void {
                    $coupon = $coupons->issue(
                        email: (string) $data['email'],
                        type: CouponType::from((string) $data['type']),
                        value: (int) $data['value'],
                        validForDays: (int) $data['valid_days'],
                        note: $data['note'] ?? null,
                    );

                    Notification::make()
                        ->title('Cupom '.$coupon->code)
                        ->body($coupon->describe().'. Válido até '.$coupon->valid_until?->format('d/m/Y').', só para '.$coupon->restricted_email.'.')
                        ->success()
                        ->persistent()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
