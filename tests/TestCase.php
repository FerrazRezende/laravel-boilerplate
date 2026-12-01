<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // A test that reaches the network is flaky and can hit a real service;
        // fake the call with Http::fake() instead.
        Http::preventStrayRequests();
    }
}
