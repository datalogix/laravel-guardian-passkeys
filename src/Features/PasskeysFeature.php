<?php

namespace Datalogix\GuardianPasskeys\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Support\HumanTime;
use Datalogix\GuardianPasskeys\Http\Controllers\PasskeyRegistrationController;
use Datalogix\GuardianPasskeys\Http\Responses\PasskeysResponse;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * The page where a logged-in user creates, renames and removes their passkeys.
 */
class PasskeysFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'account/passkeys';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.passkeys';
    }

    protected function defaultResponse(): string
    {
        return PasskeysResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 10;
    }

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'passkeys';
    }

    /**
     * Only while logging in with a passkey is on: one made here would log in nowhere.
     */
    public function isEnabled(): bool
    {
        return parent::isEnabled() && PasskeysPlugin::for($this->fortress)->getPasskeyLoginFeature()->isEnabled();
    }

    public function getOptionsUrl(): string
    {
        return $this->getEndpointUrl('options');
    }

    /**
     * @return list<array{id: int, name: string, created: array{ago: string, at: string}|null, lastUsed: array{ago: string, at: string}|null}>
     */
    public function passkeysOf(Model $user): array
    {
        $time = app(HumanTime::class);

        return array_map(fn (array $passkey): array => [
            'id' => $passkey['id'],
            'name' => $passkey['name'],
            'created' => $time->describe($passkey['created_at']),
            'lastUsed' => $time->describe($passkey['last_used_at']),
        ], app(Passkeys::class)->of($this->fortress, $user));
    }

    public function registerRoutes(): void
    {
        $middleware = $this->fortress->getAuthenticatedMiddleware();

        $this->registerPageRoute($this->getRouteSlug(), $middleware);

        Route::get($this->getRouteSlug().'/options', [PasskeyRegistrationController::class, 'options'])
            ->middleware($middleware)
            ->name($this->getEndpointName('options'));
    }
}
