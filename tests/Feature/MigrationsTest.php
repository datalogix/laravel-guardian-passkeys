<?php

namespace Datalogix\GuardianPasskeys\Tests\Feature;

use Datalogix\Guardian\Exceptions\TableConfigurationException;
use Illuminate\Support\Facades\Schema;

function migratePasskeys(string $direction): void
{
    $paths = test()->packageMigrationPaths();

    foreach ($direction === 'down' ? array_reverse($paths) : $paths as $path) {
        (require $path)->{$direction}();
    }
}

function assertPasskeysMigrated(bool $migrated): void
{
    expect(Schema::hasTable('guardian_passkeys'))->toBe($migrated);
}

test('rolling back removes what they added and nothing else', function () {
    assertPasskeysMigrated(true);

    migratePasskeys('down');

    assertPasskeysMigrated(false);
    expect(Schema::hasColumns('users', ['id', 'name', 'email', 'password']))->toBeTrue();
});

test('they run again after a rollback', function () {
    migratePasskeys('down');
    migratePasskeys('up');

    assertPasskeysMigrated(true);
});

test('running them twice changes nothing', function () {
    migratePasskeys('up');

    assertPasskeysMigrated(true);
});

test('a table of the application with the same name is not taken over', function (string $table, int $migration) {
    Schema::drop($table);
    Schema::create($table, fn ($blueprint) => $blueprint->id());

    $this->expectException(TableConfigurationException::class);
    $this->expectExceptionMessage("[{$table}] table already exists but is missing the columns");

    (require $this->packageMigrationPaths()[$migration])->up();
})->with([
    'passkeys' => ['guardian_passkeys', 0],
]);

test('the user keys are kept as strings for uuids and ulids', function () {
    expect(Schema::getColumnType('guardian_passkeys', 'authenticatable_id'))->toBeIn(['varchar', 'string', 'text']);
});
