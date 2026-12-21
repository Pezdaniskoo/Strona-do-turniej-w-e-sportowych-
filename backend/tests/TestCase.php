<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        if (! $app->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')
            || config('session.driver') !== 'array'
            || config('cache.default') !== 'array') {
            throw new \LogicException('Tests require an in-memory SQLite database, array sessions and array cache. Clear cached configuration first.');
        }

        config(['logging.default' => 'null']);

        return $app;
    }
}
