<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('course_resources', function (Blueprint $table) {
            $table->id();

            // Resource attached to a module.
            $table->foreignId('course_section_id')
                ->nullable()
                ->constrained('course_sections')
                ->cascadeOnDelete();

            // Resource attached to a lesson.
            $table->foreignId('course_lesson_id')
                ->nullable()
                ->constrained('course_lessons')
                ->cascadeOnDelete();

            $table->enum('resource_type', [
                'document',
                'interactive',
            ])->default('document');

            $table->string('title');
            $table->string('original_name');
            $table->string('storage_path');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index([
                'course_section_id',
                'resource_type',
            ]);

            $table->index([
                'course_lesson_id',
                'resource_type',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_resources');
    }
};
