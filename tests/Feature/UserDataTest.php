<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->plugin(PasskeysPlugin::make())]);
});

test('the data of the user lists the passkeys, without their keys', function () {
    $user = $this->createUser();
    $this->registerPasskey($user, 'Work laptop');

    event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), $user));

    expect($collecting->sections()['passkeys'][0])->toHaveKeys(['id', 'name', 'created_at', 'last_used_at'])->toHaveCount(4);
});

test('forgetting a user deletes their passkeys only', function () {
    $user = $this->createUser();
    $other = $this->createUser();
    $this->registerPasskey($user);
    $this->registerPasskey($other);

    Guardian::forgetUser($user);

    expect(DB::table('guardian_passkeys')->pluck('authenticatable_id')->all())->toBe([(string) $other->getKey()]);
});

test('forgetting only the secrets keeps the passkeys', function () {
    $user = $this->createUser();
    $this->registerPasskey($user);

    event(new ForgettingUserData($user, secretsOnly: true));

    expect(DB::table('guardian_passkeys')->count())->toBe(1);
});

test('without the table there is nothing to tell', function () {
    Schema::drop('guardian_passkeys');
    $fortress = Guardian::getCurrentOrDefaultFortress();
    $user = $this->createUser();

    expect(app(Passkeys::class)->of($fortress, $user))->toBe([])
        ->and(app(Passkeys::class)->credentialsOf($fortress, $user))->toBe([])
        ->and(app(Passkeys::class)->hasAny($fortress, $user))->toBeFalse();
});
