<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Datalogix\GuardianPasskeys\Support\Passkeys\RelyingParty;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialRequestOptions;

class StartPasskeyLogin
{
    public const CEREMONY = 'passkey-login';

    public function __construct(
        protected GenerateVerificationOptions $generateOptions,
        protected RelyingParty $relyingParty,
        protected PendingCeremony $pendingCeremony,
    ) {}

    /**
     * What the browser asks for a passkey with: any of this domain, as nobody said who they are yet.
     *
     * @return array<array-key, mixed>
     */
    public function __invoke(): array
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $options = $this->relyingParty->using($fortress, fn (): PublicKeyCredentialRequestOptions => ($this->generateOptions)());

        $this->pendingCeremony->start($fortress, self::CEREMONY, $options);

        return WebAuthn::toBrowserArray($options);
    }
}
