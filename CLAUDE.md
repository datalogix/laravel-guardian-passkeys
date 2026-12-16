# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
composer test                                  # vendor/bin/pest; always writes clover.xml, so it needs Xdebug (coverage mode) or PCOV: `composer test -- --no-coverage` without one
XDEBUG_MODE=coverage vendor/bin/pest --coverage --min=100   # the 100% coverage CI requires
vendor/bin/pest --filter 'a passkey logs its user in'
vendor/bin/pest tests/Feature/LoginWithPasskeyTest.php
composer lint                                  # Pint (--test --blade), PHPStan and Rector (--dry-run); composer format applies Rector and Pint. Pint --blade needs `npm install` first
npm run lint && npm run typecheck              # ESLint + Prettier (checking, also README.md and docs) and vue-tsc/tsc on the Inertia pages, against the core's components in vendor/; npm run format fixes
```

- The core comes from `../laravel-guardian` through a symlinked path repository; without that folder, as in CI, from Packagist. A change the plugin needs from the core is made in `../laravel-guardian`, never worked around here. tallkit isn't in `require-dev`: `composer require --dev datalogix/tallkit:@dev` installs it from `../tallkit` to run `tests/Tallkit`, skipped without it; revert `composer.json` after.
- CI: `.github/workflows/datalogix.yml` calls the shared `datalogix/workflows` package pipeline, with `variants` (the tests without each optional package and with inertia-laravel 2), the real databases (`database` with `database-on: newest`) and `js-composer` for the typecheck of the pages; `.github/workflows/tests.yml` calls the core's `plugin.yml` with `inertia-pages` and `tallkit` on.
- The npm scripts need Node ^22.22.2, ^24.15.0 or 26+ (`engines.node`).

## Tests

- `tests/TestCase.php` extends the core's `Datalogix\Guardian\Testing\TestCase`, adding the providers of laravel/passkeys and of the plugin, the plugin's migrations, the fixture views and `UsesPasskeys` (`registerPasskey()` and `loginWithPasskey()`, with the `VirtualAuthenticator` fixture answering as the browser, with real keys).
- `tests/Pest.php` binds `Feature/*.php` and `Feature/Framework/Livewire` to the base class: a new folder needs its line there. `Feature/Framework/Inertia` uses `InertiaTestCase` and the `inertia` group; `tests/Tallkit` (group `tallkit`) and `tests/Blade` render the two sets of bundled Livewire views.
- A test needing other fortresses or config chooses them in `defineEnvironment()` (like `PackageRoutesTest.php`), in a file of its own; helpers shared by files are traits in `tests/Concerns`.
- `tests/Unit` must not boot Laravel.

## Architecture

The plugin lets users log in with a passkey instead of the password and manage their passkeys, built on `laravel/passkeys` (whose own routes, trait and migration are not used) and using only the core's extension points.

- **`PasskeysPlugin`**: one instance per fortress (`PasskeysPlugin::make(...)`). Its `setUp()` registers the page `passkeys` (Livewire component and Inertia controller), the features `PasskeyLoginFeature` (the options and login endpoints, no page) and `PasskeysFeature`, the button of the login page (page props and the `login.after` slot), the authenticated page, the migration and the `passkeys` login method. `validate()`, while logging in with a passkey is on, requires a controller as its route action, the fortress's password confirmation for the page, a relying party id and, when `relyingPartyId` is given, every domain of the fortress inside it. `configure()` takes the options, only changing what is passed.
- **`PasskeysServiceProvider`**: `registerPluginFiles('guardian-passkeys', ...)`, the routes of laravel/passkeys ignored unless `guardian-passkeys.package_routes`, the account events (`PasskeyAccountEvent`), the `passkey` login method and the listeners of the core's events (`CollectingUserData`, `ForgettingUserData`, and `RevokingAccess` to `PasskeysRevocation`).
- **`src/Support/Passkeys`**: `Passkeys` (each user's, per fortress), `PendingCeremony` (the options in the session until the browser answers), `RelyingParty` (the domain and origins laravel/passkeys reads, set per fortress), `PasskeysRevocation` (logging out everywhere: removes the passkeys with `revokeOnLogoutEverywhere`, otherwise keeps who still has one for the `logoutWarning` of `guardian:logout`) and `CredentialReader`. `src/Http/Controllers` has the login and registration endpoints. `src/Actions` and `src/Http/Responses` are resolved through the container, like the core's.
- **Pages**: Livewire views in `resources/views/{tallkit,blade,shared}` (`shared/passkey-login` is the button the layout renders), Inertia pages in `resources/js/{vue,react}` with the `PasskeyLogin` slot in `slots/`, translated with `t()` from `resources/lines.json`.
- `resources/boost/guidelines/core.blade.php` is the Laravel Boost guideline: it follows `docs/passkeys.md`.

## Conventions

Shared by every plugin and copied from the core's `CLAUDE.md` and `docs/writing-plugins.md#conventions`: a change to one of them goes to all of them.

- Vocabulary: always `login`, `register` and `logout` (never sign in/up/out), in names, events, URLs, texts and prose; the state of a logged-in user is `authenticated*` in names; the value a user types to log in is `identifier`. The UI says "Log in", "Log out", "Register"; pt-BR "Entrar", "Sair", "Criar conta".
- Separators in names: `.` for config, session keys, route names and request attributes; `:` for commands, cache and throttle keys; `-` for publish tags, page keys, slugs, registered names and the parts of session keys; `_` for columns, config keys, account event values, their detail keys and cookies.
- Options of a page in `configure()` start with its key in camelCase, even for a single page (`deleteAccount` toggles it; `deleteAccountRouteAction`, `…RouteSlug`, `…RouteName`, `…Response`, `…MaxAttempts`, `…Layout`, `…Aliases` go to `configureFeature()`, `Response`/`MaxAttempts` only where it posts); an option about what only one page does carries its prefix too, the others are plain; durations end with their unit (`linkExpireMinutes`, `expire_hours`).
- Config in `config/guardian-{plugin}.php` keeps `tables.*` and `columns.*`, each key the default name without `guardian_` and the plugin's prefix. Migrations are dated `2026_01_01` in the plugin's range (`0000xx` the core, then alphabetically `0001xx` account, `0002xx` activity, `0003xx` br, `0004xx` devices, `0005xx` email-login, `0006xx` invitations, `0007xx` notifications, `0008xx` oauth, `0009xx` password-policy, `0010xx` privacy, `0011xx` sessions, `0012xx` two-factor, then `0013xx` passkeys).
- No `@internal`: what isn't API is `protected`/`private`; every public member is API.
- Before 1.0, breaking changes are done directly (commits like `refactor!:`, released as the next minor), with no `@deprecated` shims or fallbacks.
- English texts are the translation keys; new strings also go in `resources/lang/pt_BR.json`. `tests/Unit/TranslationsTest.php` checks them.
- Docs: `docs/<plugin>.md` and its `docs/README.md` menu, in the order of `docs/writing-plugins.md#conventions`; links to the core or another plugin are their GitHub URLs. The README only links to them and tells how to test.
- Issues and pull requests: English
- Commits: Conventional Commits
