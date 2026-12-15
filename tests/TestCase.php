<?php

namespace Datalogix\GuardianPasskeys\Tests;

use Datalogix\Guardian\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianPasskeys\PasskeysServiceProvider;
use Datalogix\GuardianPasskeys\Tests\Concerns\UsesPasskeys;
use Laravel\Passkeys\PasskeysServiceProvider as LaravelPasskeysServiceProvider;

/**
 * Guardian's own test case, with the plugin and laravel/passkeys installed.
 */
abstract class TestCase extends GuardianTestCase
{
    use UsesPasskeys;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LaravelPasskeysServiceProvider::class, PasskeysServiceProvider::class];
    }

    protected function fixtureViewPaths(): array
    {
        return [__DIR__.'/Fixtures/views/guardian'];
    }

    protected function packageMigrationPaths(): array
    {
        return [...$this->migrationsIn(dirname(__DIR__).'/database/migrations'), ...parent::packageMigrationPaths()];
    }
}
