<?php

namespace Datalogix\GuardianPasskeys\Support\Passkeys;

use Closure;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPasskeys\PasskeysPlugin;

/**
 * Who the passkeys of a fortress are for, in the words of WebAuthn: the domain they are bound to (its id) and the
 * origins allowed to use them. laravel/passkeys reads both from one config for the whole application, so they are put
 * there only while a fortress makes or checks a passkey.
 */
class RelyingParty
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function using(Fortress $fortress, Closure $callback): mixed
    {
        $plugin = PasskeysPlugin::for($fortress);
        $previous = config()->get(['passkeys.relying_party_id', 'passkeys.allowed_origins']);

        config([
            'passkeys.relying_party_id' => $plugin->getRelyingPartyId(),
            'passkeys.allowed_origins' => $plugin->getAllowedOrigins(),
        ]);

        try {
            return $callback();
        } finally {
            config($previous);
        }
    }
}
