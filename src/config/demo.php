<?php

declare(strict_types=1);

return [
    /*
    | Local demo users only. Set DEMO_PASSWORD in .env to seed the demo cast;
    | the seeder refuses to run outside local/testing and has no fallback.
    */
    'password' => env('DEMO_PASSWORD'),
];
