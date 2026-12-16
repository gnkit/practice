<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Login throttling
    |--------------------------------------------------------------------------
    |
    | "attempts,minutes" for the public auth endpoints. The attempts part is
    | capped in code at ten per minute, so a loose local AUTH_THROTTLE can
    | never weaken production brute-force protection (111).
    |
    */

    'throttle' => (static function (): string {
        $parts = array_pad(explode(',', (string) env('AUTH_THROTTLE', '10,1')), 2, '1');

        return min(10, max(1, (int) $parts[0])).','.max(1, (int) $parts[1]);
    })(),

    /*
    |--------------------------------------------------------------------------
    | Initial password and invitations
    |--------------------------------------------------------------------------
    |
    | Staff-created accounts share one initial password and must change it on
    | first login. Codes are gone; an email link is an optional extra channel
    | behind MAIL_INVITES_ENABLED. The production boot guard rejects an empty,
    | short or placeholder value.
    |
    */

    'initial_password' => env(
        'INITIAL_PASSWORD',
        env('APP_ENV') === 'production' ? null : 'Practice2026',
    ),

    'mail_invites_enabled' => filter_var(
        env('MAIL_INVITES_ENABLED', env('APP_ENV') !== 'production'),
        FILTER_VALIDATE_BOOL,
    ),

    /*
    |--------------------------------------------------------------------------
    | Per-account login throttling
    |--------------------------------------------------------------------------
    |
    | Login is limited per IIN as well as per IP: five attempts a minute and
    | twenty an hour. The key is a hash, so the cache never stores a raw IIN.
    |
    */

    'account_attempts_per_minute' => (int) env('AUTH_ACCOUNT_PER_MINUTE', 5),

    'account_attempts_per_hour' => (int) env('AUTH_ACCOUNT_PER_HOUR', 20),

    // One budget for authenticated data routes, keyed by user id. Keep 120/min
    // in production; a local Playwright run may raise it for the demo admin.
    'api_throttle_per_minute' => max(1, (int) env('API_THROTTLE_PER_MINUTE', 120)),

];
