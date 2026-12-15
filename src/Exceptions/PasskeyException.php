<?php

namespace Datalogix\GuardianPasskeys\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class PasskeyException extends ValidationException
{
    use HasRateLimitedMessage;

    /**
     * The same whether the passkey is unknown, of a user kept out, or fails the check.
     */
    public static function notAccepted(): static
    {
        return static::withMessages([
            'passkey' => [__('This passkey was not accepted. Try again, or log in another way.')],
        ]);
    }

    public static function expired(): static
    {
        return static::withMessages([
            'passkey' => [__('The time to use the passkey ran out. Please try again.')],
        ]);
    }

    public static function notCreated(): static
    {
        return static::withMessages([
            'passkey' => [__('The passkey could not be created. Please try again.')],
        ]);
    }

    public static function lastLoginMethod(): static
    {
        return static::withMessages([
            'passkey' => [__('This is the only way to log in to your account, so it cannot be deleted.')],
        ]);
    }

    public static function invalidName(): static
    {
        return static::withMessages([
            'passkey' => [__('Give the passkey a name of up to 255 characters.')],
        ]);
    }

    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('passkey', $seconds);
    }

    public static function alreadyRegistered(): static
    {
        return static::withMessages([
            'passkey' => [__('This passkey is already registered.')],
        ]);
    }
}
