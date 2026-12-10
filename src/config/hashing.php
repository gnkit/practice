<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | Argon2id is the default for new hashes. bcrypt remains supported: an
    | existing bcrypt hash verifies normally and is upgraded on login thanks
    | to rehash_on_login.
    |
    */

    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => false,
        'limit' => null,
    ],

    'argon' => [
        'memory' => env('HASH_ARGON_MEMORY', 65536),
        'threads' => env('HASH_ARGON_THREADS', 2),
        'time' => env('HASH_ARGON_TIME', 4),
        'verify' => false,
    ],

    'rehash_on_login' => true,
];
