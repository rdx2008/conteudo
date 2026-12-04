<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Esqueci minha senha" do painel. O link vai por e-mail, vale 60 minutos
 * e só funciona no site da própria profissional. A resposta é sempre a
 * mesma, exista ou não o e-mail, para ninguém descobrir quem tem conta.
 */
final class PasswordResetController extends Controller
{
    public const SENT = 'Se este e-mail tiver acesso ao painel, enviamos um link para criar uma nova senha. Confira também o spam.';

    public function __construct(private readonly CurrentTenant $current) {}

    public function request(Request $request): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);

        $user = User::query()->where('email', Str::lower(trim($data['email'])))->first();
        $tenant = $this->current->getOrFail();

        if ($user !== null && $tenant->isMember($user)) {
            $token = Password::broker()->createToken($user);
            $url = route('password.reset', ['token' => $token]).'?email='.urlencode($user->email);

            // Falha no envio não pode mudar a resposta (nem revelar a conta).
            rescue(fn () => Mail::to($user->email)->send(new NoticeMail(
                subjectLine: 'Nova senha do painel · '.$tenant->name,
                body: "Oi, *{$user->name}*!\nRecebemos um pedido para criar uma nova senha do painel de *{$tenant->name}*.\nO link vale por 60 minutos.\n\nSe não foi você, é só ignorar este e-mail: sua senha continua a mesma.",
                actionUrl: $url,
            )));
        }

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => 'a nova senha']);

        $tenant = $this->current->getOrFail();
        $user = User::query()->where('email', Str::lower(trim($data['email'])))->first();

        // Link de outro site ou de quem não é da equipe: mesmo erro de link inválido.
        $status = $user !== null && $tenant->isMember($user)
            ? Password::broker()->reset(
                ['email' => $user->email, 'password' => $data['password'], 'token' => $data['token']],
                function (User $user, string $password): void {
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    event(new PasswordReset($user));
                },
            )
            : Password::INVALID_TOKEN;

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Este link expirou ou já foi usado. Peça um novo em "Esqueci minha senha".',
            ]);
        }

        return to_route('login')->with('success', 'Senha nova criada. Já pode entrar.');
    }
}
