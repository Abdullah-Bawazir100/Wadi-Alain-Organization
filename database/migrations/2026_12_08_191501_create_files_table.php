<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('files')) {
            return;
        }

        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->string('original_name');
            $table->string('storage_key', 512)->unique();
            $table->string('thumbnail_key', 512)->nullable();
            $table->string('bucket', 120);
            $table->string('mime_type', 150)->nullable();
            $table->string('extension', 30)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('deleted_with_parent')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['folder_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
