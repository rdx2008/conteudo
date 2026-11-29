<?php

beforeEach(function () {
    config()->set('platform.required_secrets', ['MBP_TEST_SECRET_A', 'MBP_TEST_SECRET_B']);
});

afterEach(function () {
    putenv('MBP_TEST_SECRET_A');
    putenv('MBP_TEST_SECRET_B');
});

it('falha e lista as variáveis ausentes sem mostrar valores', function () {
    putenv('MBP_TEST_SECRET_A=valor-que-nao-pode-aparecer');

    $this->artisan('platform:check-secrets')
        ->expectsOutputToContain('MBP_TEST_SECRET_B')
        ->doesntExpectOutputToContain('valor-que-nao-pode-aparecer')
        ->assertFailed();
});

it('passa quando todas existem', function () {
    putenv('MBP_TEST_SECRET_A=a');
    putenv('MBP_TEST_SECRET_B=b');

    $this->artisan('platform:check-secrets')->assertSuccessful();
});
