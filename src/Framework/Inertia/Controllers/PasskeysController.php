<?php

namespace Datalogix\GuardianPasskeys\Framework\Inertia\Controllers;

use Closure;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\RegisterPasskey;
use Datalogix\GuardianPasskeys\Actions\RemovePasskey;
use Datalogix\GuardianPasskeys\Actions\RenamePasskey;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PasskeysController extends PageController
{
    protected static function page(): string
    {
        return 'passkeys';
    }

    /**
     * Not `{passkey}`: laravel/passkeys binds that parameter to its own model.
     */
    public static function endpoints(): array
    {
        return [
            'register' => ['post', '', 'register'],
            'rename' => ['patch', '/{id}', 'rename', ['id' => '[0-9]+']],
            'remove' => ['delete', '/{id}', 'remove', ['id' => '[0-9]+']],
        ];
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $feature = PasskeysPlugin::get()->getPasskeysFeature();

        return [
            'passkeys' => array_map(fn (array $passkey): array => [
                ...$passkey,
                'url' => $feature->getEndpointUrl('rename', ['id' => $passkey['id']]),
            ], $user instanceof Model ? $feature->passkeysOf($user) : []),
            'optionsUrl' => $feature->getOptionsUrl(),
        ];
    }

    public function register(Request $request): mixed
    {
        $credential = $request->input('credential');

        return $this->changing($request, fn (Model&Authenticatable $user): array => ['added', app(RegisterPasskey::class)($user, is_string($credential) ? $credential : '')]);
    }

    public function rename(Request $request, string $id): mixed
    {
        $name = (string) $request->string('name');

        return $this->changing($request, fn (Model&Authenticatable $user): ?array => app(RenamePasskey::class)($user, (int) $id, $name) ? ['renamed', trim($name)] : null);
    }

    public function remove(Request $request, string $id): mixed
    {
        return $this->changing($request, function (Model&Authenticatable $user) use ($id): ?array {
            $name = app(RemovePasskey::class)($user, (int) $id);

            return $name === null ? null : ['removed', $name];
        });
    }

    /**
     * @param  Closure(Model&Authenticatable): (array{0: string, 1: string}|null)  $change  What changed and the name of the passkey, or `null` for nothing.
     */
    protected function changing(Request $request, Closure $change): mixed
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        try {
            $changed = $change($user);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PasskeysPlugin::get()->getPasskeysUrl());
        }

        return $this->respond(
            $changed === null ? null : PasskeysPlugin::get()->getPasskeysFeature()->makeResponse(['change' => $changed[0], 'name' => $changed[1]]),
            $request,
        );
    }
}
