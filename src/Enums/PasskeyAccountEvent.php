<?php

namespace Datalogix\GuardianPasskeys\Enums;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\Concerns\HasSecurityEventDefaults;

enum PasskeyAccountEvent: string implements SecurityEventType
{
    use HasSecurityEventDefaults;

    case PasskeyAdded = 'passkey_added';

    case PasskeyRemoved = 'passkey_removed';

    public function describe(array $details = []): string
    {
        return $this->label().' ('.($details['passkey'] ?? '').')';
    }

    public function isSecurityEvent(): bool
    {
        return true;
    }

    public function label(): string
    {
        return match ($this) {
            self::PasskeyAdded => __('A passkey was added to your account'),
            self::PasskeyRemoved => __('A passkey was removed from your account'),
        };
    }

    public function lines(array $details = []): array
    {
        $replace = ['passkey' => $details['passkey'] ?? ''];

        return match ($this) {
            self::PasskeyAdded => [__('The passkey ":passkey" can now be used to log in to your account.', $replace)],
            self::PasskeyRemoved => [__('The passkey ":passkey" can no longer be used to log in to your account.', $replace)],
        };
    }
}
