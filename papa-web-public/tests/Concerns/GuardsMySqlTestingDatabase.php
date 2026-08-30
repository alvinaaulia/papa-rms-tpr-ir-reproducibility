<?php

namespace Tests\Concerns;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait GuardsMySqlTestingDatabase
{
    /**
     * @param array<int,string> $requiredTables
     */
    protected function guardMySqlTestingDatabase(array $requiredTables = []): void
    {
        if (!app()->environment('testing')) {
            $this->markTestSkipped('Test ini hanya boleh dijalankan pada APP_ENV=testing.');
        }

        $defaultConnection = (string) config('database.default');
        if (strtolower($defaultConnection) !== 'mysql') {
            $this->markTestSkipped(
                "Test ini ditujukan untuk MySQL. Koneksi aktif saat ini: {$defaultConnection}."
            );
        }

        $databaseName = (string) config("database.connections.{$defaultConnection}.database");
        $normalizedDatabaseName = strtolower($databaseName);

        if (
            $databaseName === ''
            || (!str_contains($normalizedDatabaseName, 'test') && !str_contains($normalizedDatabaseName, 'testing'))
        ) {
            $this->markTestSkipped(
                "Nama database untuk test harus mengandung 'test' atau 'testing'. Saat ini: '{$databaseName}'."
            );
        }

        foreach ($requiredTables as $tableName) {
            if (!Schema::connection($defaultConnection)->hasTable($tableName)) {
                $this->markTestSkipped("Table '{$tableName}' belum tersedia pada database test.");
            }

            try {
                DB::connection($defaultConnection)->table($tableName)->limit(1)->get();
            } catch (QueryException $exception) {
                $message = strtolower($exception->getMessage());
                if (str_contains($message, "doesn't exist") || str_contains($message, 'base table or view not found')) {
                    $this->markTestSkipped("Table '{$tableName}' belum tersedia pada database test.");
                }

                throw $exception;
            }
        }
    }
}
