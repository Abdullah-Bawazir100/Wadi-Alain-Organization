<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('files') || Schema::hasColumn('files', 'thumbnail_key')) {
            return;
        }

        Schema::table('files', function (Blueprint $table): void {
            $table->string('thumbnail_key', 512)->nullable()->after('storage_key');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('files') || ! Schema::hasColumn('files', 'thumbnail_key')) {
            return;
        }

        Schema::table('files', function (Blueprint $table): void {
            $table->dropColumn('thumbnail_key');
        });
    }
};
