<?php

namespace Datalogix\GuardianPasskeys;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PasskeysRevocation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys as LaravelPasskeys;

class PasskeysServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-passkeys', dirname(__DIR__));

        // Before the provider of that package boots: its routes log in past the authentication steps.
        if (! config('guardian-passkeys.package_routes')) {
            LaravelPasskeys::ignoreRoutes();
        }

        $this->app->scoped(Passkeys::class);
        // Scoped: what it kept while logging users out is read by the warning of guardian:logout.
        $this->app->scoped(PasskeysRevocation::class);

        Guardian::registerAccountEvents(PasskeyAccountEvent::class);
        Guardian::registerLoginMethod('passkey', fn (): string => __('Logged in with a passkey'));
    }

    public function boot(): void
    {
        Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->addSection(
            'passkeys',
            app(Passkeys::class)->of($event->fortress, $event->user),
        ));

        Event::listen(ForgettingUserData::class, function (ForgettingUserData $event): void {
            // Only public keys are kept: a restored account still logs in with its passkeys.
            if (! $event->secretsOnly) {
                app(Passkeys::class)->forget($event->user);
            }
        });

        Event::listen(RevokingAccess::class, PasskeysRevocation::class);
    }
}
