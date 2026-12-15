<?php

namespace Datalogix\GuardianPasskeys\Tests\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\RegisterPasskey;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;
use Datalogix\GuardianPasskeys\Tests\Fixtures\VirtualAuthenticator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

trait UsesPasskeys
{
    /**
     * As the user, with the password just confirmed, who is logged out again unless `$stayLoggedIn`.
     */
    protected function registerPasskey(Model&Authenticatable $user, ?string $name = null, VirtualAuthenticator $device = new VirtualAuthenticator, bool $stayLoggedIn = false): VirtualAuthenticator
    {
        $this->actingAs($user);
        Guardian::markPasswordConfirmed();

        $options = app(StartPasskeyRegistration::class)($user);
        app(RegisterPasskey::class)($user, $device->create($options), $name);

        if (! $stayLoggedIn) {
            Guardian::auth()->logout();
        }

        return $device;
    }

    /**
     * @return TestResponse<Response>
     */
    protected function loginWithPasskey(VirtualAuthenticator $device, string $path = '/login/passkey'): TestResponse
    {
        $options = $this->getJson($path.'/options')->assertOk()->json();

        return $this->post($path, ['credential' => $device->get($options)]);
    }
}
