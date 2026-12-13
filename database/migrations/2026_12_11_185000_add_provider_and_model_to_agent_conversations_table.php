<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $conversationsTable = (string) config('ai.conversations.tables.conversations', 'agent_conversations');

        if (! Schema::hasTable($conversationsTable)) {
            return;
        }

        Schema::table($conversationsTable, function (Blueprint $table) use ($conversationsTable): void {
            if (! Schema::hasColumn($conversationsTable, 'provider')) {
                $table->string('provider', 64)->nullable()->after('title');
            }

            if (! Schema::hasColumn($conversationsTable, 'model')) {
                $table->string('model', 120)->nullable()->after('provider');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $conversationsTable = (string) config('ai.conversations.tables.conversations', 'agent_conversations');

        if (! Schema::hasTable($conversationsTable)) {
            return;
        }

        Schema::table($conversationsTable, function (Blueprint $table) use ($conversationsTable): void {
            $columnsToDrop = [];

            if (Schema::hasColumn($conversationsTable, 'provider')) {
                $columnsToDrop[] = 'provider';
            }

            if (Schema::hasColumn($conversationsTable, 'model')) {
                $columnsToDrop[] = 'model';
            }

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
