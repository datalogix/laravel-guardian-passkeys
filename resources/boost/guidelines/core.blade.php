## Laravel Guardian Passkeys

`datalogix/laravel-guardian-passkeys` lets the users of a Guardian fortress log in with a passkey, from a button on the login page, instead of the password, and manage their passkeys at `/account/passkeys`. Built on `laravel/passkeys`, whose own routes, trait and migration are not used.

- Add it per fortress with `->plugin(PasskeysPlugin::make(...))`, then run the migrations (`guardian_passkeys`).
- Passkeys are bound to the domain of the fortress, or the host of `APP_URL`; `relyingPartyId` sets another, like `example.com` for its subdomains. They need HTTPS, or `localhost`.
- The page needs the password confirmation of the fortress; adding or deleting a passkey asks for it. Your own page can use the actions `StartPasskeyRegistration`, `RegisterPasskey`, `RenamePasskey` and `RemovePasskey`.
- A passkey counts as two factors: the two-factor plugin doesn't ask for a code (`multi_factor` in the context of the `LoginAttempt`). The other authentication steps still run.
- Logging a user out everywhere keeps their passkeys, and `guardian:logout` warns about them; `revokeOnLogoutEverywhere: true` removes them instead. A new password keeps them.

@verbatim
```php
use Datalogix\GuardianPasskeys\PasskeysPlugin;

Fortress::make()->product()->default()->plugin(PasskeysPlugin::make(relyingPartyId: 'example.com'));
```
@endverbatim
