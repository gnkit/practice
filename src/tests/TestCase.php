<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Simulate the same-origin SPA so Sanctum applies the stateful
        // (session + cookie) middleware stack during tests.
        $this->withHeader('Referer', 'http://localhost');
    }
}
