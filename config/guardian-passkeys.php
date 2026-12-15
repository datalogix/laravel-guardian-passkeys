<?php

return [

    /**
     * 📋 Tables.
     *
     * The tables of the plugin, on the `guardian.database_connection`: `passkeys` keeps the passkeys of
     * each user. Don't rename them after migrating: the rollback reads these names.
     */
    'tables' => [
        'passkeys' => 'guardian_passkeys',
    ],

    /**
     * 🛣️ Routes of laravel/passkeys.
     *
     * The package under this plugin has routes of its own, which log in without the authentication steps of
     * the fortress, so they are off. Turn them on only for an application using that package by itself too.
     */
    'package_routes' => false,

];
