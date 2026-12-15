<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;
use Datalogix\GuardianPasskeys\Framework\Inertia\Controllers\PasskeysController;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

function passkeyNamesOf($user): array
{
    return array_column(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user), 'name', 'id');
}

test('the page gets the passkeys, with the url to change each', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Laptop', stayLoggedIn: true);
    $id = array_key_first(passkeyNamesOf($user));

    $this->assertInertiaPage($this->inertiaGet('/account/passkeys'), 'Guardian/Passkeys', [
        'passkeys.0.name' => 'Laptop',
        'passkeys.0.url' => url("/account/passkeys/{$id}"),
        'passkeys.0.lastUsed' => null,
        'optionsUrl' => url('/account/passkeys/options'),
        'endpoints.register' => url('/account/passkeys'),
    ]);
});

test('a passkey is added', function () {
    $user = $this->loginNewUser(confirmPassword: true);
    $credential = (new VirtualAuthenticator)->create(app(StartPasskeyRegistration::class)($user));

    $this->inertiaPost('/account/passkeys', ['credential' => $credential])
        ->assertRedirect(url('/account/passkeys'))
        ->assertSessionHas('status');

    expect(passkeyNamesOf($user))->toHaveCount(1);
});

test('a passkey that was not created goes back with why', function () {
    $this->loginNewUser(confirmPassword: true);

    $this->from('/account/passkeys')->inertiaPost('/account/passkeys', ['credential' => ['not', 'a', 'string']])
        ->assertRedirect(url('/account/passkeys'))
        ->assertSessionHasErrors('passkey');
});

test('without the password confirmed, the user confirms it first', function () {
    $this->loginNewUser();

    $this->inertiaPost('/account/passkeys', ['credential' => 'anything'])->assertRedirect(url('/confirm-password'));
});

test('a passkey is renamed and removed', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Laptop');
    $this->registerPasskey($user, 'Phone', stayLoggedIn: true);
    [$laptop, $phone] = array_keys(passkeyNamesOf($user));

    $this->patch("/account/passkeys/{$laptop}", ['name' => 'Work laptop'], ['X-Inertia' => 'true'])
        ->assertRedirect(url('/account/passkeys'))
        ->assertSessionHas('status', 'The passkey was renamed to "Work laptop".');
    $this->inertiaDelete("/account/passkeys/{$phone}")
        ->assertRedirect(url('/account/passkeys'))
        ->assertSessionHas('status', 'The passkey "Phone" was deleted.');

    expect(passkeyNamesOf($user))->toBe([$laptop => 'Work laptop']);
});

test('a passkey the user does not have changes nothing', function () {
    $this->loginNewUser(confirmPassword: true);

    $this->from('/account/passkeys')->patch('/account/passkeys/999', ['name' => 'Name'], ['X-Inertia' => 'true'])->assertSessionMissing('status');
    $this->from('/account/passkeys')->inertiaDelete('/account/passkeys/999')->assertSessionMissing('status');
});

test('without a user, it only goes back', function () {
    expect(app(PasskeysController::class)->remove(Request::create('/account/passkeys/1', 'DELETE'), '1'))->toBeInstanceOf(RedirectResponse::class)
        ->and(session()->has('status'))->toBeFalse();
});
