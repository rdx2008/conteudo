<?php

namespace App\Http\Controllers\Platform;

use App\Domains\Platform\Actions\RegisterTenant;
use App\Domains\Platform\Referrals;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Support\Document;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * /seja-profissional (escopo P1). Sem JavaScript: o cupom é conferido
 * por um GET com ?cupom=, e o envio cria a conta e a 1ª fatura.
 */
final class SignupController extends Controller
{
    public function show(Request $request): View
    {
        $plans = Plan::query()->where('is_active', true)->orderBy('sort_order')->get();
        $code = trim((string) $request->query('cupom', ''));
        $coupon = null;
        $couponError = null;

        if ($code !== '') {
            try {
                $coupon = RegisterTenant::findUsable($code, CarbonImmutable::today((string) config('platform.default_timezone')));
            } catch (ValidationException $e) {
                $couponError = $e->validator->errors()->first('coupon');
            }
        }

        $referrer = app(Referrals::class)->resolve($request->query('ref'));

        return view('platform.signup', [
            'referrer' => $referrer,
            'referralDiscount' => app(Referrals::class)->discountCents(),
            'plans' => $plans,
            'selectedPlan' => $request->integer('plano') ?: $plans->first()?->id,
            'coupon' => $coupon,
            'couponCode' => $code,
            'couponError' => $couponError,
            'domain' => config('platform.domain'),
        ]);
    }

    public function store(Request $request, RegisterTenant $register): RedirectResponse
    {
        if (filled($request->input('website'))) {
            abort(422);
        }

        /** @var list<string> $reserved */
        $reserved = config('platform.reserved_slugs', []);

        $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'business_name' => ['required', 'string', 'min:2', 'max:120'],
            'owner_name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::min(10)],
            'whatsapp' => ['required', 'string', 'min:10', 'max:20'],
            'document' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Document::isValid(is_string($value) ? $value : null)) {
                    $fail('CPF ou CNPJ inválido.');
                }
            }],
            'slug' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::notIn($reserved),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (Tenant::query()->where('slug', $value)->exists()) {
                        $fail('Este endereço já está em uso. Escolha outro.');
                    }
                },
            ],
            'coupon' => ['nullable', 'string', 'max:40'],
            'ref' => ['nullable', 'string', 'max:12'],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'Já existe uma conta com este e-mail.',
            'slug.regex' => 'Use só letras minúsculas, números e hífen.',
            'slug.not_in' => 'Este endereço é reservado. Escolha outro.',
            'terms.accepted' => 'É preciso aceitar os termos de uso.',
        ], [
            'business_name' => 'o nome do negócio',
            'owner_name' => 'seu nome',
            'password' => 'a senha',
            'document' => 'o CPF ou CNPJ',
            'slug' => 'o endereço do site',
        ]);

        // Só os campos que o cadastro usa, já com o tipo certo.
        ['tenant' => $tenant, 'invoice' => $invoice] = $register([
            'plan_id' => $request->integer('plan_id'),
            'business_name' => $request->string('business_name')->trim()->toString(),
            'owner_name' => $request->string('owner_name')->trim()->toString(),
            'email' => $request->string('email')->trim()->lower()->toString(),
            'password' => $request->string('password')->toString(),
            'whatsapp' => $request->string('whatsapp')->toString(),
            'document' => $request->string('document')->toString(),
            'slug' => $request->string('slug')->toString(),
            'coupon' => $request->filled('coupon') ? $request->string('coupon')->toString() : null,
            'ref' => $request->filled('ref') ? $request->string('ref')->toString() : null,
        ]);

        if ($invoice !== null && $invoice->status->isPayable()) {
            return redirect()->to($invoice->payUrl())
                ->with('success', 'Conta criada! Pague a 1ª mensalidade para liberar o seu painel.');
        }

        return redirect()->away($tenant->url('/entrar'))
            ->with('success', 'Conta criada e liberada.');
    }
}
