<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['permissions'] ?? 'permissions', function (Blueprint $table) {
            $table->string('group', 100)->nullable()->after('name');
            $table->string('label', 150)->nullable()->after('group');
            $table->index('group');
        });

        Schema::table($tableNames['roles'] ?? 'roles', function (Blueprint $table) {
            $table->string('label', 150)->nullable()->after('name');
            $table->string('description', 500)->nullable()->after('label');
            $table->boolean('is_system')->default(false)->after('description');
        });
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['permissions'] ?? 'permissions', function (Blueprint $table) {
            $table->dropIndex(['group']);
            $table->dropColumn(['group', 'label']);
        });

        Schema::table($tableNames['roles'] ?? 'roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'is_system']);
        });
    }
};
