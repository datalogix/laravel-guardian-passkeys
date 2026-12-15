<?php

use Datalogix\Guardian\Support\Database\GuardianTables;
use Datalogix\GuardianPasskeys\Support\Passkeys\Passkeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return app(Passkeys::class)->connectionName();
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(Passkeys::class)->table();

        if (GuardianTables::isAlreadyCreated($schema, $tableName, [
            'fortress_id', 'auth_guard', 'authenticatable_type', 'authenticatable_id',
            'name', 'credential_hash', 'credential', 'last_used_at',
        ])) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->string('fortress_id', 20);
            $table->string('auth_guard', 20);
            // A string: the keys of the user may be UUIDs or ULIDs, not only integers.
            $table->string('authenticatable_type');
            $table->string('authenticatable_id', 64);
            $table->index(['authenticatable_type', 'authenticatable_id'], 'guardian_passkeys_authenticatable_idx');
            $table->string('name');
            // The id of a credential takes up to 1023 bytes and tells upper from lower case: too long for an index, and
            // compared without case by MySQL.
            $table->char('credential_hash', 64);
            $table->text('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['fortress_id', 'auth_guard', 'credential_hash'], 'guardian_passkeys_credential');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(app(Passkeys::class)->table());
    }
};
