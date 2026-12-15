<?php

namespace Datalogix\GuardianPasskeys\Framework\Livewire\Pages;

use Closure;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\RegisterPasskey;
use Datalogix\GuardianPasskeys\Actions\RemovePasskey;
use Datalogix\GuardianPasskeys\Actions\RenamePasskey;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class ManagePasskeys extends Page
{
    protected string $pageName = 'passkeys';

    /**
     * With what the browser created, from the options of the page's `options` endpoint.
     *
     * @return mixed
     */
    public function register(string $credential)
    {
        return $this->changing(fn (Model&Authenticatable $user): array => ['added', app(RegisterPasskey::class)($user, $credential)]);
    }

    /**
     * @return mixed
     */
    public function rename(int $id, string $name)
    {
        return $this->changing(fn (Model&Authenticatable $user): ?array => app(RenamePasskey::class)($user, $id, $name) ? ['renamed', trim($name)] : null);
    }

    /**
     * @return mixed
     */
    public function remove(int $id)
    {
        return $this->changing(function (Model&Authenticatable $user) use ($id): ?array {
            $name = app(RemovePasskey::class)($user, $id);

            return $name === null ? null : ['removed', $name];
        });
    }

    /**
     * @param  Closure(Model&Authenticatable): (array{0: string, 1: string}|null)  $change  What changed and the name of the passkey, or `null` for nothing.
     */
    protected function changing(Closure $change): mixed
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return null;
        }

        try {
            $changed = $change($user);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PasskeysPlugin::get()->getPasskeysUrl());
        }

        return $changed === null ? null : PasskeysPlugin::get()->getPasskeysFeature()->makeResponse(['change' => $changed[0], 'name' => $changed[1]]);
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();
        $feature = PasskeysPlugin::get()->getPasskeysFeature();

        return [
            'passkeys' => $user instanceof Model ? $feature->passkeysOf($user) : [],
            'optionsUrl' => $feature->getOptionsUrl(),
        ];
    }
}
