<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Concerns\MakesInertiaRequests;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Tests\TestCase;

abstract class InertiaTestCase extends TestCase
{
    use MakesInertiaRequests;

    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->product()->default()->emailVerification(isRequired: false)->plugin(PasskeysPlugin::make())];
    }
}
