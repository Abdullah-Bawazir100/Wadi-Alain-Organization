<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('folders') && ! Schema::hasColumns('folders', ['deleted_by', 'deleted_with_parent'])) {
            Schema::table('folders', function (Blueprint $table): void {
                $table->foreignId('deleted_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                $table->boolean('deleted_with_parent')->default(false)->after('deleted_by')->index();
            });
        }

        if (Schema::hasTable('files') && ! Schema::hasColumns('files', ['deleted_by', 'deleted_with_parent'])) {
            Schema::table('files', function (Blueprint $table): void {
                $table->foreignId('deleted_by')->nullable()->after('uploaded_by')->constrained('users')->nullOnDelete();
                $table->boolean('deleted_with_parent')->default(false)->after('deleted_by')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('folders')) {
            Schema::table('folders', function (Blueprint $table): void {
                if (Schema::hasColumn('folders', 'deleted_by')) {
                    $table->dropConstrainedForeignId('deleted_by');
                }
                if (Schema::hasColumn('folders', 'deleted_with_parent')) {
                    $table->dropColumn('deleted_with_parent');
                }
            });
        }

        if (Schema::hasTable('files')) {
            Schema::table('files', function (Blueprint $table): void {
                if (Schema::hasColumn('files', 'deleted_by')) {
                    $table->dropConstrainedForeignId('deleted_by');
                }
                if (Schema::hasColumn('files', 'deleted_with_parent')) {
                    $table->dropColumn('deleted_with_parent');
                }
            });
        }
    }
};
