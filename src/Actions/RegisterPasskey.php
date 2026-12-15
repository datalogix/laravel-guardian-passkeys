<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPasskeys\Actions\Concerns\ChangesPasskeys;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyPasswordConfirmationException;
use Datalogix\GuardianPasskeys\Support\Passkeys\CredentialReader;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Datalogix\GuardianPasskeys\Support\Passkeys\RelyingParty;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Passkeys\Support\Aaguids;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\CredentialRecord;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredentialCreationOptions;

class RegisterPasskey
{
    use ChangesPasskeys;

    public function __construct(
        protected Passkeys $passkeys,
        protected RelyingParty $relyingParty,
        protected PendingCeremony $pendingCeremony,
        protected CredentialReader $credentialReader,
    ) {}

    /**
     * Keeps the passkey the browser created with the options of `StartPasskeyRegistration`, and returns its name:
     * without `$name`, that of what keeps it, like "iCloud Keychain".
     *
     * @param  string  $credential  What the browser answered with, as JSON.
     *
     * @throws PasskeyException
     * @throws PasskeyPasswordConfirmationException
     */
    public function __invoke(Model&Authenticatable $user, string $credential, ?string $name = null): string
    {
        return $this->changingPasskeys($user, fn (): string => $this->register($user, $credential, $name));
    }

    protected function register(Model&Authenticatable $user, string $credential, ?string $name): string
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $options = $this->pendingCeremony->pull($fortress, StartPasskeyRegistration::CEREMONY, PublicKeyCredentialCreationOptions::class, ['user' => UserAttributes::keyOf($user)])
            ?? throw PasskeyException::expired();
        $response = $this->credentialReader->read($credential)?->response;

        if (! $response instanceof AuthenticatorAttestationResponse) {
            throw PasskeyException::notCreated();
        }

        try {
            $passkey = $this->relyingParty->using($fortress, fn (): CredentialRecord => WebAuthn::attestationValidator()->check(
                authenticatorAttestationResponse: $response,
                publicKeyCredentialCreationOptions: $options,
                host: (string) $options->rp->id,
            ));
        } catch (WebauthnException) {
            throw PasskeyException::notCreated();
        }

        $name = blank($name) ? Aaguids::labelFor((string) $passkey->aaguid) ?? __('Passkey') : $this->passkeyName($name);

        $this->passkeys->add($fortress, $user, $name, $passkey);

        $fortress->recordAccountEvent($user, PasskeyAccountEvent::PasskeyAdded, ['passkey' => $name]);

        return $name;
    }
}
