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

    /**
     * Always pass --force so migrate:fresh never prompts when host .env is production.
     *
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing()
    {
        return [
            '--drop-views' => false,
            '--drop-types' => false,
            '--force' => true,
        ];
    }
}
