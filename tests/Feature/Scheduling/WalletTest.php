<?php

use App\Domains\Scheduling\SchedulingException;
use App\Domains\Scheduling\Wallet;
use App\Enums\WalletEntryType;
use App\Models\Customer;
use App\Models\WalletEntry;

beforeEach(function () {
    $this->travelTo(local('2026-12-01 10:00'));
    agendaTenant();
    $this->customer = Customer::factory()->create();
    $this->wallet = app(Wallet::class);
});

it('calcula o saldo pela soma dos lançamentos', function () {
    $this->wallet->grant($this->customer, 120, null, 'manual');
    $this->wallet->debit($this->customer, 45, WalletEntryType::Adjust, note: 'Correção');

    expect($this->wallet->balance($this->customer))->toBe(75);
});

it('consome primeiro o lote que vence antes', function () {
    $late = $this->wallet->grant($this->customer, 60, now()->addDays(90), 'manual');
    $never = $this->wallet->grant($this->customer, 60, null, 'manual');
    $soon = $this->wallet->grant($this->customer, 60, now()->addDays(10), 'manual');

    $this->wallet->debit($this->customer, 90, WalletEntryType::Adjust);

    $left = fn ($lot) => (int) WalletEntry::query()->where('lot_id', $lot->id)->sum('minutes');

    expect($left($soon))->toBe(0)
        ->and($left($late))->toBe(30)
        ->and($left($never))->toBe(60);
});

it('não conta lote vencido no saldo e zera ao expirar', function () {
    $this->wallet->grant($this->customer, 60, now()->addDay(), 'manual');
    $this->wallet->grant($this->customer, 30, null, 'manual');

    $this->travel(2)->days();

    expect($this->wallet->balance($this->customer))->toBe(30)
        ->and($this->wallet->expireLots())->toBe(1)
        ->and($this->wallet->expireLots())->toBe(0)
        ->and(WalletEntry::query()->where('type', WalletEntryType::Expire)->sum('minutes'))->toEqual(-60);
});

it('recusa débito maior que o saldo', function () {
    $this->wallet->grant($this->customer, 30, null, 'manual');

    $this->wallet->debit($this->customer, 31, WalletEntryType::Adjust);
})->throws(SchedulingException::class, 'Saldo de créditos insuficiente.');

it('não permite alterar nem apagar lançamentos', function () {
    $this->wallet->grant($this->customer, 30, null, 'manual');
    $entry = WalletEntry::query()->sole();

    expect(fn () => $entry->update(['minutes' => 999]))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('isola a carteira por profissional', function () {
    $this->wallet->grant($this->customer, 60, null, 'manual');

    agendaTenant(slug: 'outra');

    expect(WalletEntry::query()->count())->toBe(0);
});
