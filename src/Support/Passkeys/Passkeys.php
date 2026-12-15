<?php

namespace Datalogix\GuardianPasskeys\Support\Passkeys;

use Closure;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\ForgetsUsers;
use Datalogix\Guardian\Support\Database\HasTable;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPasskeys\Exceptions\PasskeyException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\CredentialRecord;

/**
 * The passkeys of the users, each for the fortress it was created in.
 */
class Passkeys
{
    use ForgetsUsers, HasTable;

    public function table(): string
    {
        return config('guardian-passkeys.tables.passkeys') ?? 'guardian_passkeys';
    }

    /**
     * @throws PasskeyException When the passkey is already registered, to this user or to another.
     */
    public function add(Fortress $fortress, Model $user, string $name, CredentialRecord $credential): void
    {
        $now = now();

        try {
            $this->query()->insert([
                'fortress_id' => $fortress->getId(),
                'auth_guard' => $fortress->getGuard(),
                'authenticatable_type' => AuthenticatableType::of($user),
                'authenticatable_id' => UserAttributes::keyOf($user),
                'name' => $name,
                'credential_hash' => $this->hash($credential->publicKeyCredentialId),
                'credential' => WebAuthn::toJson($credential),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw PasskeyException::alreadyRegistered();
        }
    }

    /**
     * Gives `$check` the passkey with this id, keeps what it returns (the counter that tells a cloned passkey from the
     * original) and returns its user, or `null` when there is no such passkey or user.
     *
     * @param  Closure(CredentialRecord): CredentialRecord  $check  Throws to refuse it.
     */
    public function use(Fortress $fortress, string $credentialId, Closure $check): ?Authenticatable
    {
        if (! $this->isAvailable()) {
            return null;
        }

        // Locked, so two logins at once don't both read the same counter.
        return DB::connection($this->connectionName())->transaction(function () use ($fortress, $credentialId, $check): ?Authenticatable {
            $passkey = $this->scopeForFortress($fortress)
                ->where('credential_hash', $this->hash($credentialId))
                ->whereIn('authenticatable_type', AuthenticatableType::candidates($fortress->getUserModelClass()))
                ->lockForUpdate()
                ->first(['id', 'authenticatable_id', 'credential']);

            $user = $passkey === null ? null : $fortress->getUserProvider()->retrieveById($passkey->authenticatable_id);

            if ($user === null) {
                return null;
            }

            $credential = $check(WebAuthn::fromJson($passkey->credential, CredentialRecord::class));

            $this->query()->where('id', $passkey->id)->update([
                'credential' => WebAuthn::toJson($credential),
                'last_used_at' => now(),
                'updated_at' => now(),
            ]);

            return $user;
        });
    }

    /**
     * @return list<array{id: int, name: string, created_at: string, last_used_at: ?string}>
     */
    public function of(Fortress $fortress, Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->scopeForUser($fortress, $user)
            ->orderBy('id')
            ->get(['id', 'name', 'created_at', 'last_used_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'created_at' => $row->created_at,
                'last_used_at' => $row->last_used_at,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<CredentialRecord>
     */
    public function credentialsOf(Fortress $fortress, Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->scopeForUser($fortress, $user)
            ->pluck('credential')
            ->map(fn (string $credential): CredentialRecord => WebAuthn::fromJson($credential, CredentialRecord::class))
            ->values()
            ->all();
    }

    /**
     * Whether it had the passkey.
     */
    public function rename(Fortress $fortress, Model $user, int $id, string $name): bool
    {
        return $this->isAvailable() && $this->scopeForUser($fortress, $user)->where('id', $id)->update(['name' => $name, 'updated_at' => now()]) > 0;
    }

    /**
     * The name of the passkey removed, or `null` when the user had no such passkey.
     */
    public function remove(Fortress $fortress, Model $user, int $id): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $name = $this->scopeForUser($fortress, $user)->where('id', $id)->value('name');

        return $name !== null && $this->scopeForUser($fortress, $user)->where('id', $id)->delete() > 0 ? $name : null;
    }

    public function count(Fortress $fortress, Model $user): int
    {
        return $this->isAvailable() ? $this->scopeForUser($fortress, $user)->count() : 0;
    }

    public function hasAny(Fortress $fortress, Model $user): bool
    {
        return $this->isAvailable() && $this->scopeForUser($fortress, $user)->exists();
    }

    protected function scopeForFortress(Fortress $fortress): Builder
    {
        return $this->query()
            ->where('fortress_id', $fortress->getId())
            ->where('auth_guard', $fortress->getGuard());
    }

    protected function scopeForUser(Fortress $fortress, Model $user): Builder
    {
        return $this->scopeForFortress($fortress)
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user));
    }

    protected function hash(string $credentialId): string
    {
        return hash('sha256', $credentialId);
    }
}
