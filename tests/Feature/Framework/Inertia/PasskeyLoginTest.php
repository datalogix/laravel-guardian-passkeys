<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;

test('the login page gets the button and its urls', function () {
    $this->assertInertiaPage($this->inertiaGet('/login'), 'Guardian/Login', [
        'slots' => ['login.after' => ['PasskeyLogin']],
        'passkeyLogin.optionsUrl' => url('/login/passkey/options'),
        'passkeyLogin.loginUrl' => url('/login/passkey'),
    ]);
});

test('turned off, the page gets no urls', function () {
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeyLogin: false);

    $this->assertInertiaPage($this->inertiaGet('/login'), 'Guardian/Login', ['passkeyLogin' => null]);
});

test('a passkey logs in', function () {
    $user = $this->createUser();
    $device = $this->registerPasskey($user);

    $this->inertiaPost('/login/passkey', ['credential' => $device->get($this->getJson('/login/passkey/options')->json())])
        ->assertRedirect(Guardian::getHomeUrl());

    $this->assertAuthenticatedAs($user);
});

test('a refused passkey goes back to the login page with the error', function () {
    $this->getJson('/login/passkey/options');

    $this->inertiaPost('/login/passkey', ['credential' => (new VirtualAuthenticator)->encodedId()])
        ->assertRedirect(url('/login'))
        ->assertSessionHasErrors('passkey');
});
