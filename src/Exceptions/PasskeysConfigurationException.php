<?php

namespace Datalogix\GuardianPasskeys\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;

class PasskeysConfigurationException extends ConfigurationException
{
    public static function missingRelyingPartyId(string $fortressId): self
    {
        return new self("The fortress [{$fortressId}] has passkeys but no domain to bind them to: set APP_URL, give the fortress a `domain()`, or pass `relyingPartyId:` to the plugin.");
    }

    public static function domainOutsideRelyingParty(string $fortressId, string $domain, string $relyingPartyId): self
    {
        return new self("The fortress [{$fortressId}] binds its passkeys to [{$relyingPartyId}], which browsers refuse on its domain [{$domain}]: `relyingPartyId:` must be that domain or a parent of it.");
    }

    public static function routeActionNotAController(string $fortressId): self
    {
        return new self("The fortress [{$fortressId}] logs in with passkeys through a `passkeyLoginRouteAction:` that is not the name of a controller: it needs one with the `options()` and `login()` methods.");
    }
}
