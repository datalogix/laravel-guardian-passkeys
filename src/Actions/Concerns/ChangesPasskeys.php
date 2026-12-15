<?php

namespace Datalogix\GuardianPasskeys\Actions\Concerns;

use Closure;
use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyPasswordConfirmationException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Database\Eloquent\Model;

trait ChangesPasskeys
{
    use HasRateLimiter;

    /**
     * Limited by the page of the passkeys, per user: its actions are posted elsewhere, like Livewire's update route.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     *
     * @throws PasskeyException When over the limit.
     * @throws PasskeyPasswordConfirmationException When `$confirmed` and the password was not confirmed recently.
     */
    protected function changingPasskeys(Model $user, Closure $callback, bool $confirmed = true): mixed
    {
        // In a list: `throttleAction()` gives `true` for a callback returning `null`.
        return $this->throttleAction(
            function () use ($callback, $confirmed): array {
                // A passkey logs in without the password: whoever finds the session open must not add or remove one.
                if ($confirmed && ! Guardian::passwordWasRecentlyConfirmed()) {
                    throw PasskeyPasswordConfirmationException::requiredForChangingLoginMethods();
                }

                return [$callback()];
            },
            fn (int $seconds): never => throw PasskeyException::rateLimited($seconds),
            UserAttributes::keyOf($user),
            PasskeysPlugin::get()->getPasskeysFeature()->getMaxAttempts(),
        )[0];
    }

    /**
     * @throws PasskeyException When it is blank or too long.
     */
    protected function passkeyName(string $name): string
    {
        $name = trim($name);

        return $name === '' || mb_strlen($name) > 255 ? throw PasskeyException::invalidName() : $name;
    }
}
