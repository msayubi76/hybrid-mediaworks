<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Database-level insert-only guarantee for allocation runs and lines: any UPDATE or
 * DELETE, from any client (the app, a script, a console session), is aborted.
 *
 * The app runs on MySQL; tests run on SQLite. Each gets its own trigger syntax so the
 * same guarantee is exercised by the test suite.
 *
 * Not covered by triggers (see NOTES.md): TRUNCATE and DROP. In production the app's
 * database user should have no UPDATE, DELETE, TRUNCATE or DROP grant on these tables.
 */
return new class extends Migration
{
    private const TABLES = ['allocation_runs', 'allocation_lines'];

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (self::TABLES as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $this->triggerName($table, $operation);
                $message = "{$table} is insert-only: {$operation} is not allowed";

                match ($driver) {
                    'mysql', 'mariadb' => DB::unprepared(
                        "CREATE TRIGGER {$name} BEFORE {$operation} ON {$table} FOR EACH ROW "
                        ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'"
                    ),
                    'sqlite' => DB::unprepared(
                        "CREATE TRIGGER {$name} BEFORE {$operation} ON {$table} "
                        ."BEGIN SELECT RAISE(ABORT, '{$message}'); END"
                    ),
                    default => throw new RuntimeException("No insert-only triggers for driver [{$driver}]."),
                };
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$this->triggerName($table, $operation));
            }
        }
    }

    private function triggerName(string $table, string $operation): string
    {
        return $table.'_no_'.strtolower($operation);
    }
};
