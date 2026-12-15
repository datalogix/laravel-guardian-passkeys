<?php

namespace Datalogix\GuardianPasskeys\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(PasskeysPlugin::make())->default()]);
});

test('login offers a passkey', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/login'), [
        'Log in with a passkey',
        'The passkey was not used. Try again, or log in another way.',
    ]);

    $this->get('/login')
        ->assertSee('action="'.url('/login/passkey').'"', false)
        ->assertSee('data-options-url="'.url('/login/passkey/options').'"', false);
});

test('login shows why a passkey was refused', function () {
    $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['passkey' => ['The passkey was refused.']]))])
        ->get('/login')
        ->assertOk()
        ->assertSee('The passkey was refused.');
});
