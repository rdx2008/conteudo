<?php

namespace App\Http\Controllers\Tenant\Concerns;

use App\Domains\Monetization\CustomerAuth;
use App\Domains\Payments\CheckoutException;
use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * Quem está comprando: o cliente logado ou, sem login, a ficha achada (ou
 * criada) pelo e-mail informado. A compra fica nessa ficha; para usar o
 * que comprou, o cliente entra pelo link que recebe na confirmação.
 */
trait ResolvesBuyer
{
    protected function buyer(Request $request): Customer
    {
        $logged = app(CustomerAuth::class)->current();

        if ($logged !== null) {
            return $logged;
        }

        // Campo invisível: só robôs preenchem.
        if (filled($request->input('website'))) {
            abort(422);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
        ], [], ['name' => 'nome', 'phone' => 'WhatsApp']);

        $customer = Customer::query()->firstOrCreate(
            ['email' => mb_strtolower(trim($data['email']))],
            ['name' => $data['name'], 'phone' => $data['phone']],
        );

        if ($customer->is_blocked) {
            throw new CheckoutException('Não foi possível concluir a compra. Fale com a profissional.');
        }

        return $customer;
    }
}
