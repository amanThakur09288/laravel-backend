<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assessment_questions', function (Blueprint $table) {
            $table->string('difficulty_level', 20)
                ->default('Easy')
                ->after('marks');

            $table->unsignedTinyInteger('difficulty_score')
                ->default(1)
                ->after('difficulty_level');

            $table->string('image_path')->nullable()
                ->after('difficulty_score');
        });

        // Add the new question type while retaining all existing types.
        DB::statement("
            ALTER TABLE assessment_questions
            MODIFY type ENUM(
                'single_select',
                'multi_select',
                'true_false',
                'image_select'
            ) NOT NULL
        ");
    }

    public function down(): void
    {
        // Remove image_select questions before restoring the old enum.
        DB::table('assessment_questions')
            ->where('type', 'image_select')
            ->update(['type' => 'single_select']);

        DB::statement("
            ALTER TABLE assessment_questions
            MODIFY type ENUM(
                'single_select',
                'multi_select',
                'true_false'
            ) NOT NULL
        ");

        Schema::table('assessment_questions', function (Blueprint $table) {
            $table->dropColumn([
                'difficulty_level',
                'difficulty_score',
                'image_path',
            ]);
        });
    }
};
