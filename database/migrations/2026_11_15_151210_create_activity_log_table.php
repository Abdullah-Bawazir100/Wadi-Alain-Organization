<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();

            $table->index('created_at', 'activity_log_created_at_index');
            $table->index(['log_name', 'created_at'], 'activity_log_log_name_created_at_index');
            $table->index(['event', 'created_at'], 'activity_log_event_created_at_index');
            $table->index(['log_name', 'subject_id', 'id'], 'activity_log_log_name_subject_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
