<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shared_links')) {
            return;
        }

        Schema::create('shared_links', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted')->nullable();
            $table->string('title')->nullable();
            $table->string('resource_type', 20);
            $table->unsignedBigInteger('resource_id');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->boolean('allow_view')->default(true);
            $table->boolean('allow_download')->default(true);
            $table->string('password_hash')->nullable();
            $table->unsignedBigInteger('access_count')->default(0);
            $table->unsignedBigInteger('download_count')->default(0);
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['resource_type', 'resource_id'], 'shared_links_resource_idx');
            $table->index(['created_by', 'revoked_at', 'expires_at'], 'shared_links_creator_state_idx');
            $table->index(['department_id', 'revoked_at', 'expires_at'], 'shared_links_dept_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_links');
    }
};
