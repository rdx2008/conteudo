<?php

use App\Http\Controllers\Tenant\PasswordResetController;
use App\Mail\NoticeMail;
use App\Models\Plan;
use App\Models\User;
use Database\Factories\TenantFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

/*
| "Esqueci minha senha" do painel: link por e-mail, só para a equipe do
| site, mesma resposta exista ou não a conta.
*/

beforeEach(function () {
    Mail::fake();
    $this->tenant = TenantFactory::provisioned(plan: Plan::factory()->create(), slug: 'ana');
    $this->owner = User::factory()->create(['email' => 'ana@exemplo.com', 'password' => 'senha-antiga']);
    $this->tenant->members()->attach($this->owner->id, ['role' => 'owner']);
});

it('o login tem o link de esqueci minha senha', function () {
    $this->get(tenantUrl($this->tenant, 'esqueci-a-senha'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
});

it('manda o link para quem é da equipe', function () {
    $this->post(tenantUrl($this->tenant, 'esqueci-a-senha'), ['email' => 'ana@exemplo.com'])
        ->assertSessionHas('status', PasswordResetController::SENT);

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('ana@exemplo.com')
        && str_contains((string) $m->actionUrl, '/nova-senha/')
        && str_contains($m->subjectLine, 'Nova senha'));
});

it('não revela nem manda nada para e-mail de fora da equipe', function () {
    User::factory()->create(['email' => 'outra@exemplo.com']);

    $this->post(tenantUrl($this->tenant, 'esqueci-a-senha'), ['email' => 'outra@exemplo.com'])
        ->assertSessionHas('status', PasswordResetController::SENT);
    $this->post(tenantUrl($this->tenant, 'esqueci-a-senha'), ['email' => 'ninguem@exemplo.com'])
        ->assertSessionHas('status', PasswordResetController::SENT);

    Mail::assertNothingSent();
});

it('troca a senha com o link e o link não serve duas vezes', function () {
    $token = Password::broker()->createToken($this->owner);

    $this->get(tenantUrl($this->tenant, 'nova-senha/'.$token.'?email=ana@exemplo.com'))
        ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword')->where('email', 'ana@exemplo.com'));

    $payload = ['token' => $token, 'email' => 'ana@exemplo.com', 'password' => 'senha-nova-123', 'password_confirmation' => 'senha-nova-123'];

    $this->post(tenantUrl($this->tenant, 'nova-senha'), $payload)->assertRedirect(tenantUrl($this->tenant, 'entrar'));
    expect(Hash::check('senha-nova-123', $this->owner->fresh()->password))->toBeTrue();

    $this->post(tenantUrl($this->tenant, 'nova-senha'), $payload)->assertSessionHasErrors('email');
});

it('recusa link inválido', function () {
    $this->post(tenantUrl($this->tenant, 'nova-senha'), [
        'token' => 'invalido', 'email' => 'ana@exemplo.com', 'password' => 'senha-nova-123', 'password_confirmation' => 'senha-nova-123',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('senha-antiga', $this->owner->fresh()->password))->toBeTrue();
});
