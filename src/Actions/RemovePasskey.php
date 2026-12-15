<?php

namespace Datalogix\GuardianPasskeys\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\Concerns\ChangesPasskeys;
use Datalogix\GuardianPasskeys\Enums\PasskeyAccountEvent;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyPasswordConfirmationException;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Database\Eloquent\Model;

class RemovePasskey
{
    use ChangesPasskeys;

    public function __construct(
        protected Passkeys $passkeys,
    ) {}

    /**
     * The name of the passkey removed, or `null` when the user had no such passkey.
     *
     * @throws PasskeyException When it is the last way the user has to log in.
     * @throws PasskeyPasswordConfirmationException
     */
    public function __invoke(Model $user, int $id): ?string
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        // Two requests removing the last two passkeys at once would each still see the other one. The lock only holds
        // inside a transaction of the connection of the user, even without databaseTransactions().
        $name = $this->changingPasskeys($user, fn (): ?string => $user->getConnection()->transaction(fn (): ?string => Guardian::wrapInDatabaseTransaction(function () use ($fortress, $user, $id): ?string {
            $user->newQuery()->lockForUpdate()->find($user->getKey());

            if ($this->passkeys->count($fortress, $user) === 1 && ! $fortress->canLoginWithout($user, 'passkeys')) {
                throw PasskeyException::lastLoginMethod();
            }

            return $this->passkeys->remove($fortress, $user, $id);
        })));

        if ($name !== null) {
            $fortress->recordAccountEvent($user, PasskeyAccountEvent::PasskeyRemoved, ['passkey' => $name]);
        }

        return $name;
    }
}
