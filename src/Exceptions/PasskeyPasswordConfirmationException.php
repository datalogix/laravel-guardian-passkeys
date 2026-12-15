<?php

namespace Datalogix\GuardianPasskeys\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class PasskeyPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForChangingLoginMethods(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before changing how you log in.')],
        ]);
    }
}
