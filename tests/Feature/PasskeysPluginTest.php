<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Exceptions\PasskeysConfigurationException;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Datalogix\GuardianPasskeys\Support\Passkeys\RelyingParty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->plugin(PasskeysPlugin::make())]);
});

function passkeys(Fortress $fortress, mixed ...$options): PasskeysPlugin
{
    $fortress->product()->plugin(PasskeysPlugin::make(...$options));

    return PasskeysPlugin::for($fortress);
}

test('the login page gets the button', function () {
    $this->get('/login')->assertOk()->assertSee('guardian test slot: passkey-login '.url('/login/passkey/options').' '.url('/login/passkey'));
})->group('livewire');

test('turned off, it leaves no route, button or migration', function () {
    $plugin = PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeyLogin: false);

    expect($plugin->isEnabled())->toBeFalse()
        ->and($plugin->getPasskeyLoginFeature()->getOptionsUrl())->toBeNull()
        ->and(array_filter($plugin->getFortress()->getMigrations(), fn (bool $isUsed, string $path): bool => $isUsed && str_contains($path, 'passkeys'), ARRAY_FILTER_USE_BOTH))->toBe([]);
    $plugin->validate($plugin->getFortress());
});

test('turned off, the login page has no button', function () {
    PasskeysPlugin::for(Guardian::getCurrentOrDefaultFortress())->configure(passkeyLogin: false);

    $this->get('/login')->assertOk()->assertDontSee('passkey-login');
})->group('livewire');

test('it is a login method of the users with a passkey', function () {
    $user = $this->createUser();

    expect(Guardian::loginMethodsFor($user))->not->toContain('passkeys');

    $this->registerPasskey($user);

    expect(Guardian::loginMethodsFor($user))->toContain('passkeys');
});

test('the routes of laravel/passkeys are off', function () {
    expect(Route::has('passkey.login'))->toBeFalse()
        ->and(collect(Route::getRoutes())->map->uri()->filter(fn (string $uri): bool => str_starts_with($uri, 'passkeys') || str_starts_with($uri, 'user/passkeys'))->all())->toBe([]);
});

test('without a domain, the application url says where passkeys work', function () {
    config(['passkeys.relying_party_id' => 'app.test', 'passkeys.allowed_origins' => ['https://app.test']]);
    $plugin = passkeys(Fortress::make());

    expect($plugin->getRelyingPartyId())->toBe('app.test')
        ->and($plugin->getAllowedOrigins())->toBe(['https://app.test']);
});

test('a domain of the fortress comes before the application url', function () {
    $plugin = passkeys(Fortress::make()->domains(['one.test', 'two.test']));

    expect($plugin->getRelyingPartyId())->toBe('one.test')
        ->and($plugin->getAllowedOrigins())->toBe(['https://one.test']);

    Guardian::setCurrentDomain('two.test');
    $this->app->instance('request', Request::create('http://two.test:8080/login'));

    expect($plugin->getRelyingPartyId())->toBe('two.test')
        ->and($plugin->getAllowedOrigins())->toBe(['http://two.test:8080']);
});

test('the options win, and are kept when configured again', function () {
    $plugin = passkeys(Fortress::make()->domain('app.example.com'), relyingPartyId: 'Example.com', allowedOrigins: ['https://example.com']);
    $plugin->configure(passkeyLoginRouteSlug: 'entrar/chave');

    expect($plugin->getRelyingPartyId())->toBe('example.com')
        ->and($plugin->getAllowedOrigins())->toBe(['https://example.com']);
    $plugin->validate($plugin->getFortress());
});

test('the configuration of laravel/passkeys is put back after each use', function () {
    $before = config('passkeys');
    $fortress = passkeys(Fortress::make(), relyingPartyId: 'example.com')->getFortress();

    $during = app(RelyingParty::class)->using($fortress, fn () => config('passkeys.relying_party_id'));

    expect($during)->toBe('example.com')
        ->and(config('passkeys'))->toBe($before);
});

test('a configuration that cannot work is refused', function (Fortress $fortress, array $options, string $message) {
    config(['passkeys.relying_party_id' => null]);
    $plugin = passkeys($fortress, ...$options);

    expect(fn () => $plugin->validate($fortress))->toThrow(PasskeysConfigurationException::class, $message);
})->with([
    'no domain at all' => [fn () => Fortress::make()->product(), [], 'no domain to bind them to'],
    'a domain outside the relying party' => [fn () => Fortress::make()->domains(['app.example.com', 'badexample.com']), ['relyingPartyId' => 'example.com'], '[badexample.com]'],
    'an action that is not a controller' => [fn () => Fortress::make()->product(), ['passkeyLoginRouteAction' => ['Controller', 'login']], 'not the name of a controller'],
]);
