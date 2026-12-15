<?php

namespace Datalogix\GuardianPasskeys\Support\Passkeys;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Session\SessionState;
use Laravel\Passkeys\Support\WebAuthn;

/**
 * The options given to the browser, kept in the session until it answers: the challenge in them is what makes an
 * answer work only once, and only here.
 */
class PendingCeremony
{
    public const TTL = 300;

    public function __construct(
        protected SessionState $sessionState,
    ) {}

    /**
     * @param  array<string, mixed>  $state  What else to keep with them.
     */
    public function start(Fortress $fortress, string $name, object $options, array $state = []): void
    {
        $this->sessionState->start($this->key($fortress, $name), [...$state, 'options' => WebAuthn::toJson($options)]);
    }

    /**
     * Forgets them, whatever comes of the answer.
     *
     * @template TOptions of object
     *
     * @param  class-string<TOptions>  $class
     * @param  array<string, mixed>  $state  What they must have been kept with.
     * @return TOptions|null
     */
    public function pull(Fortress $fortress, string $name, string $class, array $state = []): ?object
    {
        $pending = $this->sessionState->getUnexpired($this->key($fortress, $name), self::TTL);
        $this->sessionState->forget($this->key($fortress, $name));

        if ($pending === null || array_intersect_key($pending, $state) !== $state) {
            return null;
        }

        return WebAuthn::fromJson($pending['options'], $class);
    }

    protected function key(Fortress $fortress, string $name): string
    {
        return $fortress->sessionKey($name);
    }
}
