<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $rolesTable = (string) config('permission.table_names.roles', 'roles');

        if (! Schema::hasColumn($rolesTable, 'is_template')) {
            Schema::table($rolesTable, function (Blueprint $table) {
                $table->boolean('is_template')->default(true)->after('is_system');
                $table->index('is_template');
            });
        }

        $columnsToDrop = array_values(array_filter([
            Schema::hasColumn('users', 'custom_role_name') ? 'custom_role_name' : null,
            Schema::hasColumn('users', 'has_custom_permissions') ? 'has_custom_permissions' : null,
        ]));

        if ($columnsToDrop !== []) {
            Schema::table('users', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $rolesTable = (string) config('permission.table_names.roles', 'roles');

        if (Schema::hasColumn($rolesTable, 'is_template')) {
            Schema::table($rolesTable, function (Blueprint $table) {
                $table->dropIndex(['is_template']);
                $table->dropColumn('is_template');
            });
        }
    }
};
