<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make()),
        Fortress::make()->admin()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make()),
    ]);
});

function passkeyCount(string $fortress): int
{
    return DB::table('guardian_passkeys')->where('fortress_id', $fortress)->count();
}

test('logging out everywhere keeps the passkeys, and the command tells who still logs in with them', function () {
    $user = $this->createUser(['email' => 'jane@example.com']);
    $this->travelTo('2026-12-01 10:00:00');
    $this->registerPasskey($user);
    $this->travelTo('2026-12-02 11:30:00');
    $device = $this->registerPasskey($user);
    Guardian::withCurrentFortress(Guardian::getFortress('admin'), fn () => $this->registerPasskey($user));
    $this->travelBack();

    $this->artisan('guardian:logout', ['users' => ['jane@example.com']])
        ->expectsOutputToContain('[product] Logging out everywhere keeps the passkeys, which still log in (revokeOnLogoutEverywhere removes them): jane@example.com has 2, the most recent added 2026-12-02 11:30:00.')
        ->expectsOutputToContain('[admin] Logging out everywhere keeps the passkeys, which still log in (revokeOnLogoutEverywhere removes them): jane@example.com has 1')
        ->assertSuccessful();

    expect(passkeyCount('product'))->toBe(2);
    $this->loginWithPasskey($device)->assertRedirect(Guardian::getHomeUrl());
    $this->assertAuthenticatedAs($user);
});

test('the command tells nothing of the users without passkeys', function () {
    $this->createUser(['email' => 'jane@example.com']);

    $this->artisan('guardian:logout', ['users' => ['jane@example.com']])
        ->doesntExpectOutputToContain('passkeys')
        ->assertSuccessful();
});

test('with revokeOnLogoutEverywhere, logging out everywhere removes the passkeys of the fortresses with it', function () {
    Event::fake([AccountEventRecorded::class]);
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(revokeOnLogoutEverywhere: true);
    $user = $this->createUser(['email' => 'jane@example.com']);
    $device = $this->registerPasskey($user, 'Phone');
    Guardian::withCurrentFortress(Guardian::getFortress('admin'), fn () => $this->registerPasskey($user));
    $this->registerPasskey($other = $this->createUser());

    $this->artisan('guardian:logout', ['users' => ['jane@example.com']])
        ->doesntExpectOutputToContain('[product] Logging out everywhere keeps the passkeys')
        ->expectsOutputToContain('[admin] Logging out everywhere keeps the passkeys')
        ->assertSuccessful();

    expect(app(Passkeys::class)->of(Guardian::getCurrentOrDefaultFortress(), $user))->toBe([])
        ->and(app(Passkeys::class)->hasAny(Guardian::getCurrentOrDefaultFortress(), $other))->toBeTrue()
        ->and(passkeyCount('admin'))->toBe(1)
        ->and($this->assertAccountEventRecorded(PasskeyAccountEvent::PasskeyRemoved, $user)->details)->toBe(['passkey' => 'Phone']);
    $this->loginWithPasskey($device)->assertSessionHasErrors('passkey');
    $this->assertGuest();
});

test('revoking the access of the other browsers, like a new password does, keeps the passkeys', function () {
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(revokeOnLogoutEverywhere: true);
    $user = $this->createUser();
    $this->registerPasskey($user);

    Guardian::revokeOtherAccess($user);

    expect(passkeyCount('product'))->toBe(1);
});

test('the fortresses where logging in with a passkey is off are left alone', function () {
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(revokeOnLogoutEverywhere: true);
    $user = $this->createUser(['email' => 'jane@example.com']);
    $this->registerPasskey($user);
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeyLogin: false);

    Guardian::logoutEverywhere($user);

    expect(passkeyCount('product'))->toBe(1)
        ->and(implode(' ', Guardian::getCurrentOrDefaultFortress()->getLogoutWarnings()))->not->toContain('passkeys');
});

test('the option is kept when configured again', function () {
    $plugin = PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress());

    expect($plugin->shouldRevokeOnLogoutEverywhere())->toBeFalse()
        ->and($plugin->configure(revokeOnLogoutEverywhere: true)->configure(passkeysMaxAttempts: 5)->shouldRevokeOnLogoutEverywhere())->toBeTrue();
});
