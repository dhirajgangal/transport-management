<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestingDatabaseGuardTest extends TestCase
{
    public function test_phpunit_cannot_use_the_development_database(): void
    {
        $this->assertSame('transportpro_testing', (string) config('database.connections.mysql.database'));
        $this->assertSame('transportpro_testing', DB::connection()->getDatabaseName());
        $this->assertNotSame('transportpro', DB::connection()->getDatabaseName());
    }
}
