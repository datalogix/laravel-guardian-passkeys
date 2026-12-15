<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPasskeys\Actions\Concerns\ChangesPasskeys;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyPasswordConfirmationException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PendingCeremony;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Passkeys as LaravelPasskeys;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

class StartPasskeyRegistration
{
    use ChangesPasskeys;

    public const CEREMONY = 'passkey-registration';

    public function __construct(
        protected GenerateRegistrationOptions $defaults,
        protected Passkeys $passkeys,
        protected PendingCeremony $pendingCeremony,
    ) {}

    /**
     * What the browser creates a passkey of `$user` with, once the password was confirmed recently.
     *
     * @return array<array-key, mixed>
     *
     * @throws PasskeyPasswordConfirmationException
     * @throws PasskeyException When over the limit of the page of the passkeys.
     */
    public function __invoke(Model&Authenticatable $user): array
    {
        return $this->changingPasskeys($user, fn (): array => $this->start($user));
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function start(Model&Authenticatable $user): array
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        // Not the options of laravel/passkeys: they need its trait on a single user model.
        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create((string) config('app.name'), PasskeysPlugin::for($fortress)->getRelyingPartyId()),
            user: $this->userEntity($fortress, $user),
            challenge: random_bytes(32),
            pubKeyCredParams: $this->defaults->supportedAlgorithms(),
            authenticatorSelection: $this->defaults->authenticatorSelection(),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            // A device that already has one of these says so, instead of creating another.
            excludeCredentials: array_map(
                fn (CredentialRecord $passkey): PublicKeyCredentialDescriptor => $passkey->getPublicKeyCredentialDescriptor(),
                $this->passkeys->credentialsOf($fortress, $user),
            ),
            timeout: LaravelPasskeys::timeout(),
        );

        $this->pendingCeremony->start($fortress, self::CEREMONY, $options, ['user' => UserAttributes::keyOf($user)]);

        return WebAuthn::toBrowserArray($options);
    }

    protected function userEntity(Fortress $fortress, Model&Authenticatable $user): PublicKeyCredentialUserEntity
    {
        $identifier = UserAttributes::get($user, $fortress->getIdentifierType()->value) ?? UserAttributes::keyOf($user);

        return PublicKeyCredentialUserEntity::create(
            name: (string) $identifier,
            id: $this->userHandle($fortress, $user),
            displayName: (string) (UserAttributes::get($user, 'name') ?? $identifier),
        );
    }

    /**
     * Kept by the device, so it tells nothing about the user. Of the fortress too: a device keeps one passkey per
     * handle on a domain, and that of one fortress would replace that of another.
     */
    protected function userHandle(Fortress $fortress, Model&Authenticatable $user): string
    {
        return hash_hmac('sha256', implode('|', [
            $fortress->getId(),
            $fortress->getGuard(),
            AuthenticatableType::of($user),
            UserAttributes::keyOf($user),
        ]), (string) config('passkeys.user_handle_secret'));
    }
}
