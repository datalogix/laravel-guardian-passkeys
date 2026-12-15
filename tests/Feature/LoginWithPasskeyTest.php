<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Steps\AcceptTermsStep;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Datalogix\GuardianPasskeys\Tests\Fixtures\RefusingStep;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make()),
        Fortress::make()->admin()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make()),
    ]);
});

function assertNotAccepted($response): void
{
    $response->assertRedirect(url('/login'))->assertSessionHasErrors(['passkey' => PasskeyException::notAccepted()->getMessage()]);
    test()->assertGuest();
}

test('a passkey logs its user in', function () {
    Event::fake([AccountEventRecorded::class]);
    $this->registerPasskey($this->createUser());
    $user = $this->createUser();
    $device = $this->registerPasskey($user);

    $this->loginWithPasskey($device)->assertRedirect(Guardian::getHomeUrl());

    $this->assertAuthenticatedAs($user);
    expect($this->assertAccountEventRecorded(AccountEvent::LoggedIn, $user)->details['method'])->toBe('passkey')
        ->and(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user)[0]['last_used_at'])->not->toBeNull();
});

test('the options ask any passkey of the domain, and are not cached', function () {
    $response = $this->getJson('/login/passkey/options')->assertOk();

    expect($response->json('rpId'))->toBe('localhost')
        ->and($response->json('userVerification'))->toBe('required')
        ->and($response->json('allowCredentials') ?? [])->toBe([])
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('an answer works only once', function () {
    $device = $this->registerPasskey($this->createUser());
    $credential = $device->get($this->getJson('/login/passkey/options')->json());

    $this->post('/login/passkey', ['credential' => $credential]);
    $this->assertAuthenticated();
    auth()->logout();

    $this->post('/login/passkey', ['credential' => $credential])
        ->assertSessionHasErrors(['passkey' => PasskeyException::expired()->getMessage()]);
    $this->assertGuest();
});

test('an answer to other options is refused', function () {
    $device = $this->registerPasskey($this->createUser());
    $credential = $device->get($this->getJson('/login/passkey/options')->json());
    $this->getJson('/login/passkey/options');

    assertNotAccepted($this->post('/login/passkey', ['credential' => $credential]));
});

test('the options expire', function () {
    $device = $this->registerPasskey($this->createUser());
    $credential = $device->get($this->getJson('/login/passkey/options')->json());

    $this->travel(PendingCeremony::TTL + 1)->seconds();

    $this->post('/login/passkey', ['credential' => $credential])
        ->assertSessionHasErrors(['passkey' => PasskeyException::expired()->getMessage()]);
    $this->assertGuest();
});

test('an unknown passkey is refused', function () {
    $this->registerPasskey($this->createUser());

    assertNotAccepted($this->loginWithPasskey(new VirtualAuthenticator));
});

test('a passkey used from another site is refused', function () {
    $device = $this->registerPasskey($this->createUser());
    $device->origin = 'https://evil.test';

    assertNotAccepted($this->loginWithPasskey($device));
});

test('a device that did not check who holds it is refused', function () {
    $device = $this->registerPasskey($this->createUser());
    $device->verifiesUser = false;

    assertNotAccepted($this->loginWithPasskey($device));
});

test('a cloned passkey, whose counter went back, is refused', function () {
    $device = $this->registerPasskey($this->createUser(), device: new VirtualAuthenticator(counter: 10));
    $device->counter = 20;
    $this->loginWithPasskey($device);
    auth()->logout();

    $device->counter = 15;

    assertNotAccepted($this->loginWithPasskey($device));
});

test('what is not a credential is refused', function (mixed $credential) {
    $this->getJson('/login/passkey/options');

    assertNotAccepted($this->post('/login/passkey', ['credential' => $credential]));
})->with([
    'nothing' => [null],
    'an array' => [['id' => 'x']],
    'no json' => ['nope'],
    'json of something else' => ['{"id":"x"}'],
    'too long' => [str_repeat('a', 70000)],
]);

test('the answer to creating a passkey does not log in', function () {
    $credential = (new VirtualAuthenticator)->create([
        'rp' => ['id' => 'localhost'],
        'user' => ['id' => 'abcd'],
        'challenge' => $this->getJson('/login/passkey/options')->json('challenge'),
    ]);

    assertNotAccepted($this->post('/login/passkey', ['credential' => $credential]));
});

test('a passkey logs in only to the fortress it was created in', function () {
    $device = $this->registerPasskey($this->createUser());

    $this->loginWithPasskey($device, '/admin/login/passkey')
        ->assertRedirect(url('/admin/login'))
        ->assertSessionHasErrors('passkey');

    $this->assertGuest();
});

test('the passkey of a user who is gone is refused', function () {
    $user = $this->createUser();
    $device = $this->registerPasskey($user);
    $user->newQuery()->whereKey($user->getKey())->toBase()->delete();

    assertNotAccepted($this->loginWithPasskey($device));
});

test('the authentication steps still run', function () {
    Guardian::getCurrentOrDefaultFortress()->authenticationStep('terms', AcceptTermsStep::class);
    $device = $this->registerPasskey($this->createUser(['name' => 'Needs Terms']));

    $this->loginWithPasskey($device)->assertSessionHasNoErrors();

    $this->assertGuest();
    expect(session()->has(Guardian::getCurrentOrDefaultFortress()->sessionKey('terms.user')))->toBeTrue();
});

test('a step that refuses to start shows why on the login page', function () {
    Guardian::getCurrentOrDefaultFortress()->authenticationStep('refusing', RefusingStep::class);
    $device = $this->registerPasskey($this->createUser());

    $this->loginWithPasskey($device)
        ->assertRedirect(url('/login'))
        ->assertSessionHasErrors(['passkey' => 'Too many codes sent.']);
    $this->assertGuest();
});

test('without the table no passkey is accepted', function () {
    Schema::drop('guardian_passkeys');

    assertNotAccepted($this->loginWithPasskey(new VirtualAuthenticator));
});

test('each endpoint has its own limit', function () {
    foreach (range(1, 30) as $ignored) {
        $this->getJson('/login/passkey/options')->assertOk();
    }

    $this->getJson('/login/passkey/options')->assertTooManyRequests();
    $this->post('/login/passkey')->assertRedirect(url('/login'));
});
