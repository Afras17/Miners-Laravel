<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Audit rows are insert only in the database itself, not just through
     * model events, so query builder updates and deletes fail too.
     */
    public function up(): void
    {
        foreach (['UPDATE', 'DELETE'] as $event) {
            $name = 'audit_logs_no_'.strtolower($event);

            match (DB::getDriverName()) {
                'sqlite' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON audit_logs
                    BEGIN SELECT RAISE(ABORT, 'audit_logs is insert only'); END"),
                'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON audit_logs
                    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is insert only'"),
                default => throw new RuntimeException('Add audit_logs insert only triggers for this driver.'),
            };
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
    }
};
