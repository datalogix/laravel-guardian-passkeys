<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\Concerns\ChangesPasskeys;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Database\Eloquent\Model;

class RenamePasskey
{
    use ChangesPasskeys;

    public function __construct(
        protected Passkeys $passkeys,
    ) {}

    /**
     * Without confirming the password: the name changes nothing of how the user logs in. Whether the user had it.
     *
     * @throws PasskeyException
     */
    public function __invoke(Model $user, int $id, string $name): bool
    {
        return $this->changingPasskeys(
            $user,
            fn (): bool => $this->passkeys->rename(Guardian::getCurrentOrDefaultFortress(), $user, $id, $this->passkeyName($name)),
            confirmed: false,
        );
    }
}
