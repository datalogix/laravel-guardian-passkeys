<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature\Framework\Livewire;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;
use Datalogix\GuardianPasskeys\Framework\Livewire\Pages\ManagePasskeys;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make())]);
});

function namesOfPasskeys($user): array
{
    return array_column(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user), 'name', 'id');
}

test('a passkey is added', function () {
    $user = $this->loginNewUser(confirmPassword: true);
    $credential = (new VirtualAuthenticator)->create(app(StartPasskeyRegistration::class)($user));

    Livewire::test(ManagePasskeys::class)
        ->call('register', $credential)
        ->assertRedirect(url('/account/passkeys'));

    expect(namesOfPasskeys($user))->toHaveCount(1)
        ->and(session('status'))->toStartWith('The passkey "');
});

test('a passkey that was not created shows why', function () {
    $this->loginNewUser(confirmPassword: true);

    Livewire::test(ManagePasskeys::class)
        ->call('register', 'nope')
        ->assertHasErrors('passkey')
        ->assertNoRedirect();
});

test('without the password confirmed, the user confirms it and comes back', function () {
    $this->loginNewUser();

    Livewire::test(ManagePasskeys::class)
        ->call('register', 'anything')
        ->assertRedirect(url('/confirm-password'));

    expect(session('url.intended'))->toBe(url('/account/passkeys'));
});

test('a passkey is renamed and removed', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Laptop');
    $this->registerPasskey($user, 'Phone', stayLoggedIn: true);
    [$laptop, $phone] = array_keys(namesOfPasskeys($user));

    Livewire::test(ManagePasskeys::class)
        ->call('rename', $laptop, 'Work laptop')
        ->assertRedirect(url('/account/passkeys'));
    expect(session('status'))->toBe('The passkey was renamed to "Work laptop".');

    Livewire::test(ManagePasskeys::class)
        ->call('remove', $phone)
        ->assertRedirect(url('/account/passkeys'));
    expect(session('status'))->toBe('The passkey "Phone" was deleted.')
        ->and(namesOfPasskeys($user))->toBe([$laptop => 'Work laptop']);
});

test('a passkey the user does not have changes nothing', function () {
    $this->loginNewUser(confirmPassword: true);

    Livewire::test(ManagePasskeys::class)->call('rename', 999, 'Name')->assertNoRedirect();
    Livewire::test(ManagePasskeys::class)->call('remove', 999)->assertNoRedirect();
});

test('a guest changes nothing', function () {
    Livewire::test(ManagePasskeys::class)
        ->assertViewHas('passkeys', [])
        ->call('remove', 1)
        ->assertNoRedirect();
});
