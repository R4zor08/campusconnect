<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Migrate a fresh isolated schema for each test run.
     * Combined with phpunit.xml sqlite :memory: so local MySQL data is never touched.
     */
    use RefreshDatabase;
}
