<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function tearDown(): void
    {
        \App\Models\Rules\PayrollRateSetting::flushSchemaColumnCache();

        // Several research integration tests intentionally build a minimal
        // MySQL schema and reset Laravel's migration state. Remove that schema
        // before the next RefreshDatabase class starts. This is strictly
        // limited to the dedicated *_testing database.
        if (! RefreshDatabaseState::$migrated && app()->environment('testing')) {
            $database = (string) config('database.connections.mysql.database');
            if (str_ends_with($database, '_testing')) {
                Schema::dropAllTables();
            }
        }

        parent::tearDown();
    }
}
