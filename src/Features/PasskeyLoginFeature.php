<?php

namespace Datalogix\GuardianPasskeys\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\Guardian\Http\Responses\LoginResponse;
use Datalogix\GuardianPasskeys\Http\Controllers\PasskeyLoginController;
use Illuminate\Support\Facades\Route;

/**
 * Two endpoints behind the button of the login page, with no page of its own.
 */
class PasskeyLoginFeature extends Feature
{
    protected function defaultRouteAction(): string
    {
        return PasskeyLoginController::class;
    }

    protected function defaultRouteSlug(): string
    {
        return 'login/passkey';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.login.passkey';
    }

    protected function defaultResponse(): string
    {
        return LoginResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 30;
    }

    protected function page(): string
    {
        return 'passkey-login';
    }

    public function getOptionsUrl(): ?string
    {
        return $this->isEnabled() ? $this->getEndpointUrl('options') : null;
    }

    public function registerRoutes(): void
    {
        $controller = $this->getRouteAction();

        Route::get($this->getRouteSlug().'/options', [$controller, 'options'])
            ->middleware(array_filter([RedirectIfAuthenticated::class, $this->throttleMiddleware(endpoint: 'options')]))
            ->name($this->getEndpointName('options'));

        Route::post($this->getRouteSlug(), [$controller, 'login'])
            ->middleware(array_filter([RedirectIfAuthenticated::class, $this->throttleMiddleware()]))
            ->name($this->getRouteName());
    }
}
