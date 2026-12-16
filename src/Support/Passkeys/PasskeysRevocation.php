<?php

namespace Datalogix\GuardianPasskeys\Support\Passkeys;

use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Database\Eloquent\Model;

/**
 * What logging out everywhere does to the passkeys: removes them in the fortresses with `revokeOnLogoutEverywhere`,
 * and in the others keeps them and tells `guardian:logout`, through `warning()`, who still logs in with one.
 */
class PasskeysRevocation
{
    /**
     * @var array<string, list<string>> The users who kept passkeys, by fortress.
     */
    protected array $kept = [];

    public function __construct(
        protected Passkeys $passkeys,
    ) {}

    /**
     * A new password or two-factor secret (not `everywhere`) keeps them: a passkey is a way to log in, like the
     * password, which the user removes on the page of the passkeys.
     */
    public function handle(RevokingAccess $event): void
    {
        if (! $event->everywhere) {
            return;
        }

        // Like the rest of logging out everywhere, in every fortress: each passkey logs in only to its own.
        foreach (Guardian::getFortresses() as $fortress) {
            if (PasskeysPlugin::enabledFor($fortress)) {
                $this->revoke($fortress, $event->user);
            }
        }
    }

    /**
     * The users logged out everywhere who still log in to this fortress with a passkey, or `null`.
     */
    public function warning(Fortress $fortress): ?string
    {
        $users = $this->kept[$fortress->getId()] ?? [];

        return $users === []
            ? null
            : 'Logging out everywhere keeps the passkeys, which still log in (revokeOnLogoutEverywhere removes them): '.implode('; ', $users).'.';
    }

    protected function revoke(Fortress $fortress, Model $user): void
    {
        $passkeys = $this->passkeys->of($fortress, $user);

        if ($passkeys === []) {
            return;
        }

        if (! PasskeysPlugin::for($fortress)->shouldRevokeOnLogoutEverywhere()) {
            $identifier = UserAttributes::get($user, $fortress->getIdentifierType()->value) ?? $user->getKey();
            $this->kept[$fortress->getId()][] = sprintf('%s has %d, the most recent added %s', $identifier, count($passkeys), max(array_column($passkeys, 'created_at')));

            return;
        }

        foreach ($passkeys as $passkey) {
            $name = $this->passkeys->remove($fortress, $user, $passkey['id']);

            if ($name !== null) {
                $fortress->recordAccountEvent($user, PasskeyAccountEvent::PasskeyRemoved, ['passkey' => $name]);
            }
        }
    }
}
