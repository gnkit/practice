<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Simulate the same-origin SPA so Sanctum applies the stateful
        // (session + cookie) middleware stack during tests. The SPA sends its
        // default locale on every request; without this, Laravel's HTTP test
        // client injects en-us and every response would be English.
        $this->withHeader('Referer', 'http://localhost');
        $this->withHeader('Accept-Language', 'ru');
    }
}
