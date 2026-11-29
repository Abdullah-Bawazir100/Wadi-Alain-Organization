<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('departments_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['department_id', 'user_id']);
        });

        if (Schema::hasColumn('users', 'department_id')) {
            $now = now();

            DB::table('users')
                ->whereNotNull('department_id')
                ->orderBy('id')
                ->each(function (object $user) use ($now): void {
                    DB::table('departments_users')->insert([
                        'department_id' => $user->department_id,
                        'user_id' => $user->id,
                        'is_active' => (bool) $user->is_active,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                });

            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('department_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'department_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('department_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('departments')
                    ->nullOnDelete();
            });
        }

        DB::table('departments_users')
            ->orderBy('id')
            ->each(function (object $pivot): void {
                DB::table('users')
                    ->where('id', $pivot->user_id)
                    ->whereNull('department_id')
                    ->update(['department_id' => $pivot->department_id]);
            });

        Schema::dropIfExists('departments_users');
    }
};
