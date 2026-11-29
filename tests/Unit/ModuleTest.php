<?php

use App\Enums\Module;

it('sempre inclui os módulos base', function () {
    expect(Module::sanitize([]))->toBe([Module::Scheduling, Module::Bio]);
});

it('descarta valores desconhecidos e duplicados', function () {
    $result = Module::sanitize(['vault', 'vault', 'nao-existe', Module::Vip]);

    expect($result)->toBe([Module::Scheduling, Module::Bio, Module::Vault, Module::Vip]);
});

it('mantém a ordem de declaração do enum', function () {
    $result = Module::sanitize(['directory', 'packages', 'streaming']);

    expect(array_map(fn (Module $m) => $m->value, $result))
        ->toBe(['scheduling', 'bio', 'packages', 'streaming', 'directory']);
});

it('marca só agenda e link na bio como base', function () {
    $base = array_filter(Module::cases(), fn (Module $m) => $m->isBase());

    expect(array_values($base))->toBe([Module::Scheduling, Module::Bio]);
});

it('tem rótulo e descrição para todo módulo', function (Module $module) {
    expect($module->label())->not->toBeEmpty()
        ->and($module->description())->not->toBeEmpty();
})->with(Module::cases());
