<?php

namespace Datalogix\GuardianPasskeys\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPasskeys\PasskeysPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make())->default()]);
});

test('the page lists the passkeys and adds one', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Work "laptop"');
    $this->registerPasskey($user, stayLoggedIn: true);

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/passkeys'), [
        'Passkeys',
        'Log in with the fingerprint, the face or the PIN of your device, or with a security key, instead of your password.',
        'Not used yet',
        'Rename',
        'Delete',
        'Add a passkey',
        "This browser can't create passkeys.",
        'The passkey was not created. Please try again.',
    ]);

    $this->get('/account/passkeys')
        ->assertSee('data-options-url="'.url('/account/passkeys/options').'"', false)
        ->assertSee('Work &quot;laptop&quot;', false);
});

test('the page says when there are no passkeys', function () {
    $this->loginNewUser();

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/passkeys'), ['You have no passkeys yet.']);
});
