<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Laravel\Passkeys\Passkeys;
use ReflectionProperty;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    // Static, so the tests before this one may have turned them off.
    (new ReflectionProperty(Passkeys::class, 'registersRoutes'))->setValue(null, true);
    $app['config']->set('guardian-passkeys.package_routes', true);
});

test('an application using laravel/passkeys by itself keeps its routes', function () {
    expect(Passkeys::shouldRegisterRoutes())->toBeTrue();
});
