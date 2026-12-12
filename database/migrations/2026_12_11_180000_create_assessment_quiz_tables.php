<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_quizzes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            $table->enum('mode', ['practice', 'exam']);

            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('attempts_allowed')->default(1);

            $table->unsignedInteger('total_marks')->default(0);
            $table->unsignedInteger('passing_marks')->default(0);

            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);

            $table->enum('status', ['draft', 'published', 'closed'])
                ->default('draft');

            $table->timestamps();

            $table->index(['status', 'created_by']);
        });

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('assessment_quiz_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->text('question_text');

            $table->enum('type', [
                'single_select',
                'multi_select',
                'true_false',
            ]);

            $table->unsignedInteger('marks')->default(1);
            $table->text('explanation')->nullable();
            $table->unsignedInteger('sort_order');

            $table->timestamps();

            $table->unique([
                'assessment_quiz_id',
                'sort_order',
            ]);
        });

        Schema::create('assessment_options', function (Blueprint $table) {
            $table->id();

            $table->foreignId('assessment_question_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('option_text');
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('sort_order');

            $table->timestamps();

            $table->unique([
                'assessment_question_id',
                'sort_order',
            ]);
        });

        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('assessment_quiz_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();

            $table->enum('status', [
                'in_progress',
                'submitted',
                'expired',
            ])->default('in_progress');

            $table->decimal('score', 8, 2)->nullable();

            $table->unsignedInteger('correct_answers')->default(0);
            $table->unsignedInteger('wrong_answers')->default(0);
            $table->unsignedInteger('unanswered')->default(0);

            $table->timestamps();

            $table->index(
                ['assessment_quiz_id', 'user_id', 'status'],
                'assessment_attempt_owner_status_idx'
            );
        });

        Schema::create('assessment_attempt_questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('assessment_attempt_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('assessment_question_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->unsignedInteger('question_order');

            // Snapshot preserves the original question for an active attempt.
            $table->json('question_snapshot');

            $table->json('selected_option_ids')->nullable();

            $table->boolean('is_correct')->nullable();
            $table->decimal('marks_awarded', 8, 2)->default(0);
            $table->timestamp('answered_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['assessment_attempt_id', 'question_order'],
                'assessment_attempt_question_order_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_attempt_questions');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessment_options');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('assessment_quizzes');
    }
};