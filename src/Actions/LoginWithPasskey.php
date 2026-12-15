<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Support\Passkeys\CredentialReader;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Datalogix\GuardianPasskeys\Support\Passkeys\RelyingParty;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\CredentialRecord;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

class LoginWithPasskey
{
    public function __construct(
        protected Passkeys $passkeys,
        protected RelyingParty $relyingParty,
        protected PendingCeremony $pendingCeremony,
        protected CredentialReader $credentialReader,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    /**
     * @param  string  $credential  What the browser answered with, as JSON.
     *
     * @throws PasskeyException
     */
    public function __invoke(string $credential): PostAuthenticationFlowResult
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $options = $this->pendingCeremony->pull($fortress, StartPasskeyLogin::CEREMONY, PublicKeyCredentialRequestOptions::class)
            ?? throw PasskeyException::expired();

        $user = $this->findUser($fortress, $credential, $options);

        if (! $user instanceof Authenticatable || $fortress->cannotAccess($user)) {
            throw PasskeyException::notAccepted();
        }

        // The device and a fingerprint, a face or a PIN: two factors already, which `multi_factor` tells the steps.
        try {
            return $this->postAuthenticationFlow->handle(new LoginAttempt($user, false, 'passkey', ['multi_factor' => true]));
        } catch (ValidationException $exception) {
            throw PasskeyException::withMessages(['passkey' => Arr::flatten($exception->errors())]);
        }
    }

    protected function findUser(Fortress $fortress, string $credential, PublicKeyCredentialRequestOptions $options): ?Authenticatable
    {
        $credential = $this->credentialReader->read($credential);
        $response = $credential?->response;

        if (! $credential instanceof PublicKeyCredential || ! $response instanceof AuthenticatorAssertionResponse) {
            return null;
        }

        try {
            return $this->relyingParty->using($fortress, fn (): ?Authenticatable => $this->passkeys->use(
                $fortress,
                $credential->rawId,
                fn (CredentialRecord $passkey): CredentialRecord => WebAuthn::assertionValidator()->check(
                    credentialRecord: $passkey,
                    authenticatorAssertionResponse: $response,
                    publicKeyCredentialRequestOptions: $options,
                    host: (string) $options->rpId,
                    userHandle: $passkey->userHandle,
                ),
            ));
        } catch (WebauthnException) {
            return null;
        }
    }
}
