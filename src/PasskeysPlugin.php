<?php

namespace Datalogix\GuardianPasskeys;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Exceptions\PasskeysConfigurationException;
use Datalogix\GuardianPasskeys\Features\PasskeyLoginFeature;
use Datalogix\GuardianPasskeys\Features\PasskeysFeature;
use Datalogix\GuardianPasskeys\Framework\Inertia\Controllers\PasskeysController;
use Datalogix\GuardianPasskeys\Framework\Livewire\Pages\ManagePasskeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Datalogix\GuardianPasskeys\Support\Passkeys\PasskeysRevocation;
use Illuminate\Database\Eloquent\Model;

/**
 * Logging in with a passkey instead of the password, for a fortress: one instance each, made with
 * `PasskeysPlugin::make(...)`. The login page gets a button, and users manage their passkeys at `/account/passkeys`.
 * A passkey checks the device and who holds it: the logins it makes skip the second factor, but not the other steps. Passkeys are
 * bound to a domain: the one of the fortress, or the host of `APP_URL`, unless `relyingPartyId` says otherwise.
 */
class PasskeysPlugin extends AbstractPlugin
{
    protected ?string $relyingPartyId = null;

    /**
     * @var list<string>|null
     */
    protected ?array $allowedOrigins = null;

    protected bool $revokeOnLogoutEverywhere = false;

    public function getId(): string
    {
        return 'passkeys';
    }

    /**
     * While logging in with a passkey is on.
     */
    public function isEnabled(): bool
    {
        return $this->getPasskeyLoginFeature()->isEnabled();
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, ['passkeys' => ManagePasskeys::class]);
        Guardian::registerPages(Framework::Inertia, ['passkeys' => PasskeysController::class]);

        $fortress->features([PasskeyLoginFeature::class, PasskeysFeature::class]);
        $this->getPasskeyLoginFeature()->configure();
        $this->getPasskeysFeature()->configure();

        $urls = fn (): array => [
            'optionsUrl' => $this->getPasskeyLoginFeature()->getOptionsUrl(),
            'loginUrl' => $this->getPasskeyLoginFeature()->getUrl(),
        ];

        $fortress
            ->pageProps('login', 'passkeys', fn (): array => ['passkeyLogin' => $this->isEnabled() ? $urls() : null])
            // Rendered by the layout, which has no data of the page.
            ->slot('login.after', 'passkeys', livewire: fn () => $this->isEnabled() ? view('guardian::passkey-login', $urls())->render() : '', inertia: 'PasskeyLogin') // @phpstan-ignore argument.type (a view of the plugin, which Larastan doesn't load)
            ->authenticatedPage('passkeys', 'Passkeys', order: 35)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_001300_create_passkeys_table.php', fn (): bool => $this->isEnabled())
            ->loginMethod('passkeys', fn (Model $user): bool => $this->isEnabled() && app(Passkeys::class)->hasAny($this->fortress, $user))
            ->logoutWarning('passkeys', fn (Fortress $fortress): ?string => app(PasskeysRevocation::class)->warning($fortress));
    }

    /**
     * Only what is passed changes: calling it again keeps the rest.
     *
     * @param  string|Closure|array<int, string>|false|null  $passkeyLoginRouteAction
     * @param  string|Closure|array<int, string>|false|null  $passkeysRouteAction
     * @param  list<string>|null  $passkeysAliases
     * @param  string|null  $relyingPartyId  The domain the passkeys are bound to, like `example.com`: they work on it and on its subdomains.
     * @param  list<string>|null  $allowedOrigins  Where passkeys may be used from, like `https://app.example.com`.
     * @param  bool|null  $revokeOnLogoutEverywhere  Removes the passkeys of the users logged out everywhere, instead of
     *                                               keeping them and warning `guardian:logout`.
     */
    public function configure(
        ?bool $passkeyLogin = null,
        string|Closure|array|false|null $passkeyLoginRouteAction = null,
        ?string $passkeyLoginRouteSlug = null,
        ?string $passkeyLoginRouteName = null,
        string|Closure|null $passkeyLoginResponse = null,
        int|false|null $passkeyLoginMaxAttempts = null,
        ?bool $passkeys = null,
        string|Closure|array|false|null $passkeysRouteAction = null,
        ?string $passkeysRouteSlug = null,
        ?string $passkeysRouteName = null,
        string|Closure|null $passkeysResponse = null,
        int|false|null $passkeysMaxAttempts = null,
        BackedEnum|string|null $passkeysLayout = null,
        ?array $passkeysAliases = null,
        ?string $relyingPartyId = null,
        ?array $allowedOrigins = null,
        ?bool $revokeOnLogoutEverywhere = null,
    ): static {
        // Endpoints without a page: no layout and no aliases.
        $this->configureFeature($this->getPasskeyLoginFeature(), $passkeyLogin, $passkeyLoginRouteAction, $passkeyLoginRouteSlug, $passkeyLoginRouteName, $passkeyLoginResponse, $passkeyLoginMaxAttempts);
        $this->configureFeature($this->getPasskeysFeature(), $passkeys, $passkeysRouteAction, $passkeysRouteSlug, $passkeysRouteName, $passkeysResponse, $passkeysMaxAttempts, $passkeysLayout, $passkeysAliases);

        $this->relyingPartyId = $relyingPartyId === null ? $this->relyingPartyId : strtolower($relyingPartyId);
        $this->allowedOrigins = $allowedOrigins ?? $this->allowedOrigins;
        $this->revokeOnLogoutEverywhere = $revokeOnLogoutEverywhere ?? $this->revokeOnLogoutEverywhere;

        return $this;
    }

    public function validate(Fortress $fortress): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        if (! is_string($this->getPasskeyLoginFeature()->getRouteAction())) {
            throw PasskeysConfigurationException::routeActionNotAController($fortress->getId());
        }

        if ($this->getPasskeysFeature()->isEnabled()) {
            $fortress->ensurePasswordConfirmation('passkeys');
        }

        $relyingPartyId = $this->getRelyingPartyId();

        if ($relyingPartyId === '') {
            throw PasskeysConfigurationException::missingRelyingPartyId($fortress->getId());
        }

        foreach ($this->relyingPartyId === null ? [] : $fortress->getDomains() as $domain) {
            if ($domain !== $relyingPartyId && ! str_ends_with($domain, '.'.$relyingPartyId)) {
                throw PasskeysConfigurationException::domainOutsideRelyingParty($fortress->getId(), $domain, $relyingPartyId);
            }
        }
    }

    public function getPasskeyLoginFeature(): PasskeyLoginFeature
    {
        return $this->fortress->getFeature(PasskeyLoginFeature::class);
    }

    public function getPasskeysFeature(): PasskeysFeature
    {
        return $this->fortress->getFeature(PasskeysFeature::class);
    }

    public function getPasskeysUrl(): ?string
    {
        return $this->getPasskeysFeature()->getUrl();
    }

    /**
     * The domain the passkeys are bound to. With several domains and no `relyingPartyId`, the one of the request: a
     * passkey then works only on the domain it was created on.
     */
    public function getRelyingPartyId(): string
    {
        return $this->relyingPartyId ?? $this->currentDomain() ?? (string) config('passkeys.relying_party_id');
    }

    /**
     * @return list<string>
     */
    public function getAllowedOrigins(): array
    {
        if ($this->allowedOrigins !== null) {
            return $this->allowedOrigins;
        }

        $domain = $this->currentDomain();

        if ($domain === null) {
            return config('passkeys.allowed_origins');
        }

        // With the scheme and the port of the request, which only its routes on that domain answer.
        return [request()->getHost() === $domain ? request()->getSchemeAndHttpHost() : 'https://'.$domain];
    }

    public function shouldRevokeOnLogoutEverywhere(): bool
    {
        return $this->revokeOnLogoutEverywhere;
    }

    protected function currentDomain(): ?string
    {
        $domains = $this->fortress->getDomains();
        $current = Guardian::getCurrentDomain();

        return in_array($current, $domains, true) ? $current : ($domains[0] ?? null);
    }
}
