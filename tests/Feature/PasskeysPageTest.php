<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPasskeys\Actions\RemovePasskey;
use Datalogix\GuardianPasskeys\Actions\RenamePasskey;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyPasswordConfirmationException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make())]);
});

function passkeyIdsOf(User $user): array
{
    return array_column(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user), 'id');
}

test('the page lists the passkeys of the user', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Work laptop');
    $this->registerPasskey($this->createUser(), 'Not mine');

    $this->actingAs($user)->get('/account/passkeys')->assertOk()
        ->assertSee('guardian test page: passkeys')
        ->assertSee(url('/account/passkeys/options'))
        ->assertSee(':Work laptop')
        ->assertDontSee('Not mine');
})->group('livewire');

test('it is in the menu of a logged-in user', function () {
    expect(array_column(Guardian::getCurrentOrDefaultFortress()->getAuthenticatedPages(), 'url', 'page'))->toHaveKey('passkeys', url('/account/passkeys'));
});

test('guests are sent to log in', function () {
    $this->get('/account/passkeys')->assertRedirect(url('/login'));
    $this->getJson('/account/passkeys/options')->assertUnauthorized();
});

test('the options need the password confirmed, and say where to confirm it', function () {
    $this->actingAs($this->createUser());

    $this->getJson('/account/passkeys/options')
        ->assertStatus(409)
        ->assertExactJson(['redirect' => url('/confirm-password')]);

    expect(session('url.intended'))->toBe(url('/account/passkeys'));
});

test('with the password confirmed, the options are given and not cached', function () {
    $this->loginNewUser(confirmPassword: true);

    $response = $this->getJson('/account/passkeys/options')->assertOk();

    expect($response->json('rp.id'))->toBe('localhost')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('asking for options too often is refused', function () {
    $this->loginNewUser(confirmPassword: true);

    foreach (range(1, 10) as $ignored) {
        $this->getJson('/account/passkeys/options')->assertOk();
    }

    $this->getJson('/account/passkeys/options')->assertStatus(429)->assertJsonValidationErrors('passkey');
});

test('a passkey is renamed without confirming the password again', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Old name');
    session()->flush();
    $this->actingAs($user);

    expect(app(RenamePasskey::class)($user, passkeyIdsOf($user)[0], '  New name  '))->toBeTrue()
        ->and(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user)[0]['name'])->toBe('New name');
});

test('only a passkey of the user is renamed', function () {
    $other = $this->createUser();
    $this->registerPasskey($other, 'Theirs');
    $user = $this->loginNewUser();

    expect(app(RenamePasskey::class)($user, passkeyIdsOf($other)[0], 'Mine'))->toBeFalse()
        ->and(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $other)[0]['name'])->toBe('Theirs');
});

test('a name must have something, and not too much', function (string $name) {
    $user = $this->createUser();
    $this->registerPasskey($user, stayLoggedIn: true);

    expect($this->validationErrorsOf(fn () => app(RenamePasskey::class)($user, passkeyIdsOf($user)[0], $name)))
        ->toBe(PasskeyException::invalidName()->errors());
})->with(['blank' => ['   '], 'too long' => [str_repeat('a', 256)]]);

test('a passkey is removed and recorded', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser();
    $this->registerPasskey($user, 'Old phone', stayLoggedIn: true);
    $this->registerPasskey($user, 'New phone', stayLoggedIn: true);

    expect(app(RemovePasskey::class)($user, passkeyIdsOf($user)[0]))->toBe('Old phone')
        ->and(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user))->toHaveCount(1);
    $this->assertAccountEventRecorded(PasskeyAccountEvent::PasskeyRemoved, $user, ['passkey' => 'Old phone']);
});

test('removing needs the password confirmed recently', function () {
    $user = $this->createUser();
    $this->registerPasskey($user);
    session()->flush();
    $this->actingAs($user);

    $this->expectException(PasskeyPasswordConfirmationException::class);

    app(RemovePasskey::class)($user, passkeyIdsOf($user)[0]);
});

test('a passkey of another user is not removed', function () {
    $other = $this->createUser();
    $this->registerPasskey($other);
    $user = $this->loginNewUser(confirmPassword: true);

    expect(app(RemovePasskey::class)($user, passkeyIdsOf($other)[0]))->toBeNull()
        ->and(passkeyIdsOf($other))->toHaveCount(1);
});

test('the last way to log in is not removed', function () {
    Guardian::getCurrentOrDefaultFortress()->withoutLoginMethod('password');
    $user = $this->createUser();
    $this->registerPasskey($user, stayLoggedIn: true);

    expect($this->validationErrorsOf(fn () => app(RemovePasskey::class)($user, passkeyIdsOf($user)[0])))->toBe(PasskeyException::lastLoginMethod()->errors())
        ->and(passkeyIdsOf($user))->toHaveCount(1);
});

test('with a password, the last passkey is removed', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, stayLoggedIn: true);

    expect(app(RemovePasskey::class)($user, passkeyIdsOf($user)[0]))->not->toBeNull();
});

test('changing passkeys too often is refused', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, stayLoggedIn: true);
    $id = passkeyIdsOf($user)[0];

    foreach (range(1, 10) as $ignored) {
        app(RenamePasskey::class)($user, $id, 'Name');
    }

    $this->expectRateLimited(PasskeyException::class);

    app(RenamePasskey::class)($user, $id, 'Name');
});

test('turned off, the page has no route and is not in the menu', function () {
    $plugin = PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeys: false);

    expect($plugin->getPasskeysUrl())->toBeNull()
        ->and($plugin->getPasskeysFeature()->isEnabled())->toBeFalse();
});

test('without logging in with a passkey, there is no page', function () {
    $plugin = PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeyLogin: false);

    expect($plugin->getPasskeysFeature()->isEnabled())->toBeFalse();
});

test('the page needs the password confirmation of the fortress', function () {
    $fortress = Fortress::make()->id('app')->login()->plugin(PasskeysPlugin::make());

    expect(fn () => PasskeysPlugin::for($fortress)->validate($fortress))->toThrow(PasswordConfirmationConfigurationException::class);

    PasskeysPlugin::for($fortress)->configure(passkeys: false)->validate($fortress);
});

test('the response tells what changed', function (string $change, string $status) {
    $this->actingAs($this->createUser());

    $response = PasskeysPlugin::get()->getPasskeysFeature()->makeResponse(['change' => $change, 'name' => 'Laptop'])->toResponse(request());

    expect($response->getTargetUrl())->toBe(url('/account/passkeys'))
        ->and(session('status'))->toBe($status);
})->with([
    ['added', 'The passkey "Laptop" was added.'],
    ['renamed', 'The passkey was renamed to "Laptop".'],
    ['removed', 'The passkey "Laptop" was deleted.'],
]);

test('without the table there is nothing to rename or remove', function () {
    $user = $this->createUser();
    $fortress = Guardian::getCurrentOrDefaultFortress();
    Schema::drop('guardian_passkeys');

    expect(app(Passkeys::class)->rename($fortress, $user, 1, 'Name'))->toBeFalse()
        ->and(app(Passkeys::class)->remove($fortress, $user, 1))->toBeNull()
        ->and(app(Passkeys::class)->count($fortress, $user))->toBe(0);
});
