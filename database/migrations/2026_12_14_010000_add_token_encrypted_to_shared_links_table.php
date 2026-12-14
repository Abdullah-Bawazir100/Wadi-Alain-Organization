<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shared_links') || Schema::hasColumn('shared_links', 'token_encrypted')) {
            return;
        }

        Schema::table('shared_links', function (Blueprint $table): void {
            $table->text('token_encrypted')->nullable()->after('token_hash');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shared_links') || ! Schema::hasColumn('shared_links', 'token_encrypted')) {
            return;
        }

        Schema::table('shared_links', function (Blueprint $table): void {
            $table->dropColumn('token_encrypted');
        });
    }
};
