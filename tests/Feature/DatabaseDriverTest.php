<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseDriverTest extends TestCase
{
    public function test_connection_uses_the_driver_selected_by_the_ci_matrix(): void
    {
        $expectedDriver = getenv('EXPECTED_DB_DRIVER') ?: config('database.default');

        $actualDriver = DB::connection()->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);

        $this->assertSame($expectedDriver, $actualDriver);
    }
}
