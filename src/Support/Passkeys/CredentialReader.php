<?php

namespace Datalogix\GuardianPasskeys\Support\Passkeys;

use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;

class CredentialReader
{
    public const MAX_LENGTH = 65536;

    /**
     * The credential the browser answered with, as JSON, or `null` when it is not one.
     */
    public function read(string $credential): ?PublicKeyCredential
    {
        if ($credential === '' || strlen($credential) > self::MAX_LENGTH) {
            return null;
        }

        try {
            return WebAuthn::fromJson($credential, PublicKeyCredential::class);
        } catch (Throwable) {
            // Typed by whoever sends it: each layer it is encoded in (JSON, base64url, CBOR) throws its own exceptions.
            return null;
        }
    }
}
