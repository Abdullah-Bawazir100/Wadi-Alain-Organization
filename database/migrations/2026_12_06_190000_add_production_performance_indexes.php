<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $activityLogTable = (string) config('activitylog.table_name', 'activity_log');

        $this->addIndexIfMissing($activityLogTable, 'created_at', 'activity_log_created_at_index');
        $this->addIndexIfMissing($activityLogTable, ['log_name', 'created_at'], 'activity_log_log_name_created_at_index');
        $this->addIndexIfMissing($activityLogTable, ['event', 'created_at'], 'activity_log_event_created_at_index');
        $this->addIndexIfMissing($activityLogTable, ['log_name', 'subject_id', 'id'], 'activity_log_log_name_subject_id_id_index');

        $this->addIndexIfMissing('departments_users', ['user_id', 'is_active'], 'departments_users_user_id_is_active_index');
        $this->addIndexIfMissing('departments_users', ['department_id', 'is_active'], 'departments_users_department_id_is_active_index');

        $this->addIndexIfMissing('users', 'is_active', 'users_is_active_index');
        $this->addIndexIfMissing('departments', 'is_active', 'departments_is_active_index');
    }

    public function down(): void
    {
        $activityLogTable = (string) config('activitylog.table_name', 'activity_log');

        $this->dropIndexIfExists($activityLogTable, 'activity_log_created_at_index');
        $this->dropIndexIfExists($activityLogTable, 'activity_log_log_name_created_at_index');
        $this->dropIndexIfExists($activityLogTable, 'activity_log_event_created_at_index');
        $this->dropIndexIfExists($activityLogTable, 'activity_log_log_name_subject_id_id_index');

        $this->dropIndexIfExists('departments_users', 'departments_users_user_id_is_active_index');
        $this->dropIndexIfExists('departments_users', 'departments_users_department_id_is_active_index');
    }

    /**
     * @param  string|list<string>  $columns
     */
    private function addIndexIfMissing(string $table, string|array $columns, string $indexName): void
    {
        if (! Schema::hasTable($table) || Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, static function (Blueprint $blueprint) use ($columns, $indexName): void {
            $blueprint->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, static function (Blueprint $blueprint) use ($indexName): void {
            $blueprint->dropIndex($indexName);
        });
    }
};
