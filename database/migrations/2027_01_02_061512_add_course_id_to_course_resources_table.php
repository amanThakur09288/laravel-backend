
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->foreignId('course_id')
                ->nullable()
                ->after('id')
                ->constrained('courses')
                ->cascadeOnDelete();
        });

        // Preserve existing module and lesson resources by assigning
        // their parent course.
        DB::statement('
            UPDATE course_resources cr
            INNER JOIN course_sections cs
                ON cs.id = cr.course_section_id
            SET cr.course_id = cs.course_id
            WHERE cr.course_id IS NULL
        ');

        DB::statement('
            UPDATE course_resources cr
            INNER JOIN course_lessons cl
                ON cl.id = cr.course_lesson_id
            INNER JOIN course_sections cs
                ON cs.id = cl.course_section_id
            SET cr.course_id = cs.course_id
            WHERE cr.course_id IS NULL
        ');

        Schema::table('course_resources', function (Blueprint $table) {
            $table->index(['course_id', 'resource_type']);
        });
    }

    public function down(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'resource_type']);
            $table->dropConstrainedForeignId('course_id');
        });
    }
};
