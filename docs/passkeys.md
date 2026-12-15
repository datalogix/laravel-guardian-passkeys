# Passkeys

Passkeys for Laravel Guardian: users log in with the fingerprint, the face or the PIN of their device, or with a security key, instead of the password.

It is built on [`laravel/passkeys`](https://github.com/laravel/passkeys), with the routes, table and login of Guardian in place of its own. The trait, the migration and the npm package of `laravel/passkeys` are not needed.

## Installation

```bash
composer require datalogix/laravel-guardian-passkeys
```

Add the plugin to each fortress that offers it:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\PasskeysPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(PasskeysPlugin::make()));
```

Then run the migrations, which create the `guardian_passkeys` table:

```bash
php artisan migrate
```

Browsers only use passkeys over HTTPS, or on `localhost`. With Inertia, publish the pages again: the button is a component of the `slots` folder, and the page of the passkeys a page of its own.

## Managing passkeys

Users create, rename and delete their passkeys at `/account/passkeys` (`PasskeysPlugin::get()->getPasskeysUrl()`), listed among the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user). Each passkey shows when it was added and last used.

- Adding or deleting one asks for the password first, as a passkey logs in without it. Renaming doesn't.
- Without a name, the passkey takes that of what keeps it, like "iCloud Keychain", or "Passkey".
- A user who can't log in another way (no password, no other passkey or login method) can't delete the last one.
- The options of a new passkey work once, for 5 minutes, in the same session.

The page needs the [password confirmation](https://github.com/datalogix/laravel-guardian/blob/main/docs/passwords.md#password-confirmation) of the fortress. The same actions work on a page of your own; each throws a `PasskeyException`, a validation error of `passkey`, when refused, and a `PasswordConfirmationException` without a recent confirmation:

```php
use Datalogix\GuardianPasskeys\Actions\RegisterPasskey;
use Datalogix\GuardianPasskeys\Actions\RemovePasskey;
use Datalogix\GuardianPasskeys\Actions\RenamePasskey;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;

// Given to navigator.credentials.create() in the browser.
$options = app(StartPasskeyRegistration::class)($user);

// The answer of the browser, as JSON. Returns the name of the passkey.
$name = app(RegisterPasskey::class)($user, $request->input('credential'), name: 'Work laptop');

app(RenamePasskey::class)($user, $id, 'Phone'); // false when the user has no such passkey
app(RemovePasskey::class)($user, $id); // its name, or null
```

`app(Passkeys::class)->of($fortress, $user)` (`Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys`) lists the passkeys of a user.

## Logging in

The login page gets a "Log in with a passkey" button, hidden in browsers without passkeys. Nobody types an identifier: the passkey tells who the user is.

- The device must check who holds it, with a fingerprint, a face or a PIN.
- A passkey logs in only to the fortress it was created in.
- A passkey is two factors already (the device, and the fingerprint, face or PIN), so the [two-factor](https://github.com/datalogix/laravel-guardian-two-factor/blob/main/docs/two-factor.md) plugin doesn't ask for a code. The other authentication steps still run, with `multi_factor` set to `true` in the context of the `LoginAttempt`.
- `Guardian::loginMethodsFor($user)` gives `passkeys` for the users with one.

## Domains

A passkey is bound to a domain, and works on it and on its subdomains. Changing that domain leaves every passkey made before without use.

| Fortress              | The passkeys are bound to                                       |
| --------------------- | --------------------------------------------------------------- |
| Without a domain      | The host of `APP_URL`, and they are used only from that URL     |
| With a domain         | That domain                                                     |
| With several domains  | The one each was created on: it doesn't work on the others      |
| With `relyingPartyId` | That domain, shared by all the domains of the fortress under it |

```php
Fortress::make()
    ->product()
    ->domains(['app.example.com', 'www.example.com'])
    ->plugin(PasskeysPlugin::make(relyingPartyId: 'example.com'))
```

A `relyingPartyId` that isn't a domain of the fortress or a parent of it throws a `PasskeysConfigurationException`.

## Options

| Option           | Default                 | Description                                                         |
| ---------------- | ----------------------- | ------------------------------------------------------------------- |
| `passkeyLogin`   | `true`                  | `false` turns logging in with a passkey off, and the page with it   |
| `passkeys`       | `true`                  | `false` turns the page of the passkeys off                          |
| `relyingPartyId` | see [domains](#domains) | The domain the passkeys are bound to, like `example.com`            |
| `allowedOrigins` | the URL of the domain   | Where passkeys may be used from, like `['https://app.example.com']` |

`passkeyLoginRouteAction`, `passkeyLoginRouteSlug`, `passkeyLoginRouteName` and `passkeyLoginResponse`: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `passkeyLoginMaxAttempts` is 30 a minute per IP address, counted apart for the options and for logging in.

`passkeysRouteAction`, `passkeysRouteSlug`, `passkeysRouteName`, `passkeysResponse`, `passkeysLayout` and `passkeysAliases`: the same, for the page. `passkeysMaxAttempts` is 10 changes a minute per user.

In `config/guardian-passkeys.php`:

| Key               | Default             | Description                                                                                                          |
| ----------------- | ------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `tables.passkeys` | `guardian_passkeys` | The table                                                                                                            |
| `package_routes`  | `false`             | Keeps the routes of `laravel/passkeys`, which skip the authentication steps: only for an application using it itself |

The `timeout` and the `user_handle_secret` (the application key by default) come from the config of `laravel/passkeys`.

## Pages

- **Passkeys** (`passkeys`): with Livewire, the `guardian::passkeys` view; with Inertia, the `Passkeys` page. The browser asks for the options of a new passkey at `/account/passkeys/options`, which answers 409 with where to confirm the password when it is needed.
- **The login button**: with Livewire, the `guardian::passkey-login` view, with the button in `guardian::passkey-login-button`; with Inertia, the `PasskeyLogin` component of the `slots` folder. It reads the `passkeyLogin` prop (`optionsUrl` and `loginUrl`, or `null` when off). The browser asks for the options at `/login/passkey/options` and posts the `credential`, as JSON, to `/login/passkey`.

## Account events

| [Account event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) | Details             | When                  |
| ----------------------------------------------------------------------------------------------------- | ------------------- | --------------------- |
| `LoggedIn`                                                                                            | `method`: `passkey` | The user logged in    |
| `PasskeyAdded` (security event)                                                                       | `passkey`: its name | A passkey was created |
| `PasskeyRemoved` (security event)                                                                     | `passkey`: its name | A passkey was deleted |

## Deleted users

[Forgetting a user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#deleted-users) deletes their passkeys. A soft-deleted user keeps them, as only public keys are stored. The data export lists their names and dates, in `passkeys`.

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): the tags of this plugin are `guardian-passkeys-config` and `guardian-passkeys-lang`
