<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\RegisterPasskey;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;
use Illuminate\Support\Facades\Event;
use Laravel\Passkeys\Support\Aaguids;
use Symfony\Component\Uid\Uuid;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()->plugin(PasskeysPlugin::make()),
        Fortress::make()->admin()->plugin(PasskeysPlugin::make()),
    ]);
});

/**
 * As the user, with the password just confirmed.
 */
function confirmedAs($user)
{
    test()->actingAs($user);
    Guardian::markPasswordConfirmed();

    return $user;
}

function passkeysOf($user): array
{
    return app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user);
}

test('the options say who the passkey is for', function () {
    $user = $this->createUser(['name' => 'Jane', 'email' => 'jane@example.com']);

    $options = app(StartPasskeyRegistration::class)(confirmedAs($user));

    expect($options['rp'])->toBe(['id' => 'localhost', 'name' => 'Guardian Tests'])
        ->and($options['user']['name'])->toBe('jane@example.com')
        ->and($options['user']['displayName'])->toBe('Jane')
        ->and($options['authenticatorSelection']['residentKey'])->toBe('required');
});

test('the handle kept by the device is apart for each user and fortress', function () {
    $start = app(StartPasskeyRegistration::class);
    $user = $this->createUser();

    $handles = [$start(confirmedAs($user))['user']['id'], $start($user)['user']['id'], $start(confirmedAs($this->createUser()))['user']['id']];
    Guardian::setCurrentFortress(Guardian::getFortress('admin'));
    $handles[] = $start(confirmedAs($user))['user']['id'];

    expect($handles[1])->toBe($handles[0])
        ->and(array_unique($handles))->toHaveCount(3);
});

test('the passkeys the user has are left out of the options', function () {
    $user = $this->createUser();
    $device = $this->registerPasskey($user);

    expect(array_column(app(StartPasskeyRegistration::class)(confirmedAs($user))['excludeCredentials'], 'id'))->toBe([$device->encodedId()])
        ->and(app(StartPasskeyRegistration::class)(confirmedAs($this->createUser()))['excludeCredentials'] ?? [])->toBe([]);
});

test('a passkey is kept with its name and recorded', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser();

    $this->registerPasskey($user, '  Work laptop ');

    expect(array_column(passkeysOf($user), 'name'))->toBe(['Work laptop']);
    $this->assertAccountEventRecorded(PasskeyAccountEvent::PasskeyAdded, $user, ['passkey' => 'Work laptop']);
});

test('without a name, it takes that of what keeps it', function () {
    $user = $this->createUser();
    $aaguid = (string) array_key_first(Aaguids::all());

    $this->registerPasskey($user);
    $this->registerPasskey($user, device: new VirtualAuthenticator(aaguid: Uuid::fromString($aaguid)->toBinary()));

    expect(array_column(passkeysOf($user), 'name'))->toBe(['Passkey', Aaguids::labelFor($aaguid)]);
});

test('the same passkey is not registered twice', function () {
    $device = $this->registerPasskey($this->createUser());

    $errors = $this->validationErrorsOf(fn () => $this->registerPasskey($this->createUser(), device: $device));

    expect($errors)->toBe(PasskeyException::alreadyRegistered()->errors());
});

test('the options are only for the user who asked', function () {
    $options = app(StartPasskeyRegistration::class)(confirmedAs($this->createUser()));
    $other = $this->createUser();

    $errors = $this->validationErrorsOf(fn () => app(RegisterPasskey::class)(confirmedAs($other), (new VirtualAuthenticator)->create($options)));

    expect($errors)->toBe(PasskeyException::expired()->errors())
        ->and(passkeysOf($other))->toBe([]);
});

test('the options expire', function () {
    $user = $this->createUser();
    $options = app(StartPasskeyRegistration::class)(confirmedAs($user));
    $this->travel(PendingCeremony::TTL + 1)->seconds();

    expect($this->validationErrorsOf(fn () => app(RegisterPasskey::class)($user, (new VirtualAuthenticator)->create($options))))
        ->toBe(PasskeyException::expired()->errors());
});

test('an answer that fails the check is refused', function (VirtualAuthenticator $device) {
    $user = $this->createUser();

    expect($this->validationErrorsOf(fn () => $this->registerPasskey($user, device: $device)))->toBe(PasskeyException::notCreated()->errors())
        ->and(passkeysOf($user))->toBe([]);
})->with([
    'from another site' => fn () => new VirtualAuthenticator(origin: 'https://evil.test'),
    'without checking who holds it' => fn () => new VirtualAuthenticator(verifiesUser: false),
]);

test('what is not a credential is refused', function () {
    $user = $this->createUser();
    app(StartPasskeyRegistration::class)(confirmedAs($user));

    expect($this->validationErrorsOf(fn () => app(RegisterPasskey::class)($user, 'nope')))->toBe(PasskeyException::notCreated()->errors());
});

test('the event tells the user about the passkey', function () {
    expect(PasskeyAccountEvent::PasskeyAdded->isSecurityEvent())->toBeTrue()
        ->and(PasskeyAccountEvent::PasskeyAdded->describe(['passkey' => 'Work laptop']))->toBe('A passkey was added to your account (Work laptop)')
        ->and(PasskeyAccountEvent::PasskeyAdded->lines(['passkey' => 'Work laptop']))->toBe(['The passkey "Work laptop" can now be used to log in to your account.']);
});
