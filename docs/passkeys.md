# Passkeys

> Passkeys for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): users log in with the fingerprint, the face or the PIN of their device, or with a security key, instead of the password.

It is built on [`laravel/passkeys`](https://github.com/laravel/passkeys), with the routes, table and login of Guardian in place of its own. The trait, the migration and the npm package of `laravel/passkeys` are not needed.

## Installation

```bash
composer require datalogix/laravel-guardian-passkeys
php artisan migrate
```

The migration creates the `guardian_passkeys` table, while `passkeyLogin` is on.

```php
use Datalogix\GuardianPasskeys\PasskeysPlugin;

Fortress::make()->product()->default()->plugin(PasskeysPlugin::make());
```

- The page of the passkeys needs the [password confirmation](https://github.com/datalogix/laravel-guardian/blob/main/docs/passwords.md#password-confirmation) of the fortress, which every preset has. Without it, `validate()` throws a `PasswordConfirmationConfigurationException`.
- The passkeys need a domain: that of the fortress, or the host of `APP_URL`. Without one, `validate()` throws a `PasskeysConfigurationException` (see [domains](#domains)).
- Browsers only use passkeys over HTTPS, or on `localhost`.
- With Inertia, publish the pages again: the button is a component of the `slots` folder, and the page of the passkeys a page of its own.

## Managing passkeys

Users create, rename and delete their passkeys on the [passkeys page](#pages). Each passkey shows when it was added and last used.

- Adding or deleting one asks for the password first, as a passkey logs in without it. Renaming doesn't.
- Without a name, the passkey takes that of what keeps it, like "iCloud Keychain", or "Passkey".
- A user who can't log in another way (no password, no other passkey or login method) can't delete the last one.

The same actions work on a page of your own. Each throws a `PasskeyException` (a validation error of `passkey`) when refused. Starting, adding and deleting also throw a `PasskeyPasswordConfirmationException` (a `PasswordConfirmationException`) without a recent confirmation:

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

The options the browser gets, to log in or to create a passkey, work once, for 5 minutes, in the same session.

## Logging out everywhere

A passkey logs in without the password and without a two-factor code, so whoever took over an account may have added one. [Logging a user out everywhere](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#logging-a-user-out-everywhere) keeps the passkeys by default, in every fortress with logging in with a passkey on:

- `guardian:logout` warns, for each fortress, who still logs in with a passkey, how many they have and when the most recent was added (`[product] ... jane@example.com has 2, the most recent added 2026-12-02 11:30:00`). The user, or you, then removes those not theirs.
- With `revokeOnLogoutEverywhere: true`, it removes the passkeys of the user in that fortress instead, recording a `passkey_removed` [account event](#account-events) for each. The user adds them again, with the password.

```php
PasskeysPlugin::make(revokeOnLogoutEverywhere: true)
```

`Guardian::logoutEverywhere()` called in your own code warns nothing: check `app(Passkeys::class)->of($fortress, $user)` first, or turn the option on.

A new password, or `revokeOtherAccess()` after a new two-factor secret, keeps the passkeys: a passkey is a way to log in like the password, not something a session holds. The user removes them on the [passkeys page](#pages).

## Domains

A passkey is bound to a domain, and works on it and on its subdomains. Changing that domain leaves every passkey made before without use.

| Fortress              | The passkeys are bound to                                                                                   |
| --------------------- | ----------------------------------------------------------------------------------------------------------- |
| Without a domain      | `passkeys.relying_party_id` of `laravel/passkeys` (the host of `APP_URL`), used only from `allowed_origins` |
| With a domain         | That domain                                                                                                 |
| With several domains  | The one each was created on: it doesn't work on the others                                                  |
| With `relyingPartyId` | That domain, shared by all the domains of the fortress under it                                             |

```php
Fortress::make()
    ->product()
    ->domains(['app.example.com', 'www.example.com'])
    ->plugin(PasskeysPlugin::make(relyingPartyId: 'example.com'))
```

Every domain of the fortress must be the `relyingPartyId` or a subdomain of it, or `validate()` throws a `PasskeysConfigurationException`.

## Users' data

[Forgetting a user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#deleted-users) deletes their passkeys. A soft-deleted user keeps them, as only public keys are stored. The data export lists their names and dates, in `passkeys`.

## Options

| Option                     | Default                                                                                         |                                                                                                                                                                                                               |
| -------------------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `passkeyLogin`             | `true`                                                                                          | Logging in with a passkey. `false` also turns the page of the passkeys off, and skips the migration                                                                                                           |
| `passkeyLogin*`            |                                                                                                 | [The options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page), without `Layout` and `Aliases`: the endpoints of the button have no page of their own |
| `passkeyLoginRouteAction`  | `PasskeyLoginController::class`                                                                 | Only the name of a controller with the `options()` and `login()` methods; anything else throws a `PasskeysConfigurationException`                                                                             |
| `passkeyLoginMaxAttempts`  | `30`                                                                                            | A minute per IP address, counted apart for the options and for logging in                                                                                                                                     |
| `passkeys`                 | `true`                                                                                          | The page of the passkeys. `false` keeps the button of the login page                                                                                                                                          |
| `passkeys*`                |                                                                                                 | [The options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page)                                                                                        |
| `passkeysMaxAttempts`      | `10`                                                                                            | A minute per user and IP address, counting the options asked for and the passkeys added, renamed and deleted                                                                                                  |
| `relyingPartyId`           | none (see [domains](#domains))                                                                  | The domain the passkeys are bound to, like `example.com`                                                                                                                                                      |
| `allowedOrigins`           | `passkeys.allowed_origins` (`APP_URL`) without a domain; with one, the URL of the domain in use | Where passkeys may be used from, like `['https://app.example.com']`                                                                                                                                           |
| `revokeOnLogoutEverywhere` | `false`                                                                                         | Removes the passkeys of a user logged out everywhere, instead of keeping them and warning `guardian:logout` (see [logging out everywhere](#logging-out-everywhere))                                           |

## Pages

| Page                               | Path                                                   | Route name              | URL                                       |
| ---------------------------------- | ------------------------------------------------------ | ----------------------- | ----------------------------------------- |
| Passkeys (`passkeys`)              | `account/passkeys`, and its `/options`                 | `auth.account.passkeys` | `PasskeysPlugin::get()->getPasskeysUrl()` |
| The login button (`passkey-login`) | `login/passkey` (posted), and its `/options` (fetched) | `auth.login.passkey`    |                                           |

- **Passkeys**: with Livewire, the `guardian::passkeys` view; with Inertia, the `Passkeys` page. Listed among the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user) as "Passkeys", at order 35. The browser asks for the options of a new passkey at `/account/passkeys/options`, which answers 409 with where to confirm the password when it is needed, and 429 over `passkeysMaxAttempts`.
- **The login button**: the `passkeys` slot of `login.after` (see [features and pages](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#features-and-pages)): with Livewire, the `guardian::passkey-login` view, with the button in `guardian::passkey-login-button`; with Inertia, the `PasskeyLogin` component of the `slots` folder. It reads the `passkeyLogin` prop of the login page (`optionsUrl` and `loginUrl`, or `null` when off). The browser asks for the options at `/login/passkey/options` and posts the `credential`, as JSON, to `/login/passkey`.

## Account events

| Value             | Case                                  | Security event | Details                                                                                                            |
| ----------------- | ------------------------------------- | -------------- | ------------------------------------------------------------------------------------------------------------------ |
| `logged_in`       | `AccountEvent::LoggedIn`              | no             | `method`: `passkey`                                                                                                |
| `passkey_added`   | `PasskeyAccountEvent::PasskeyAdded`   | yes            | `passkey`: the name of the passkey                                                                                 |
| `passkey_removed` | `PasskeyAccountEvent::PasskeyRemoved` | yes            | `passkey`: the name of the passkey, also for each one removed on [logging out everywhere](#logging-out-everywhere) |

All are kept by default, and the security events sent by default: see [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) and [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events). The [notifications plugin](https://github.com/datalogix/laravel-guardian-notifications/blob/main/docs/notifications.md) sends them to the user.

## Configuration

In `config/guardian-passkeys.php`:

| Key               | Default             |                                                                                                                      |
| ----------------- | ------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `tables.passkeys` | `guardian_passkeys` | The table                                                                                                            |
| `package_routes`  | `false`             | Keeps the routes of `laravel/passkeys`, which skip the authentication steps: only for an application using it itself |

The `relying_party_id`, `allowed_origins`, `timeout` and `user_handle_secret` (the application key by default) come from the config of `laravel/passkeys`.

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-passkeys-config` and `guardian-passkeys-lang`.
