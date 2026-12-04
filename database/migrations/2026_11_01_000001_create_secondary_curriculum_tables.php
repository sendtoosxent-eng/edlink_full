<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('framework', 40);
            $t->string('stage', 30);
            $t->unsignedSmallInteger('academic_year');
            $t->string('cohort', 100);
            $t->json('policy');
            $t->string('source_url', 1000);
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
            $t->index(['school_id', 'academic_year', 'stage']);
        });
        Schema::create('curriculum_bindings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->foreignId('term_id')->constrained();
            $t->foreignId('school_class_id')->constrained();
            $t->foreignId('student_id')->constrained();
            $t->timestamps();
            $t->unique(['school_id', 'student_id', 'term_id'], 'curriculum_binding_unique');
        });
        Schema::create('curriculum_outcomes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->foreignId('subject_id')->constrained();
            $t->unsignedTinyInteger('senior');
            $t->unsignedTinyInteger('term_number');
            $t->string('code', 80);
            $t->string('topic');
            $t->text('outcome');
            $t->text('competency');
            $t->json('skills')->nullable();
            $t->string('source_url', 1000);
            $t->timestamps();
            $t->unique(['profile_id', 'subject_id', 'code'], 'curriculum_outcome_unique');
        });
        Schema::create('curriculum_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->string('title');
            $t->text('theme');
            $t->string('source_url', 1000);
            $t->unsignedSmallInteger('start_year');
            $t->unsignedSmallInteger('end_year');
            $t->json('student_ids');
            $t->json('milestones');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('curriculum_assessments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->foreignId('term_id')->constrained();
            $t->foreignId('school_class_id')->constrained();
            $t->foreignId('subject_id')->nullable()->constrained();
            $t->foreignId('project_id')->nullable()->constrained('curriculum_projects');
            $t->string('title');
            $t->string('kind', 40);
            $t->string('project_phase', 40)->nullable();
            $t->text('instructions')->nullable();
            $t->json('outcome_ids');
            $t->json('rubric');
            $t->json('questions');
            $t->json('policy_snapshot');
            $t->json('roster');
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->string('venue')->nullable();
            $t->string('status', 20)->default('draft');
            $t->text('review_note')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'term_id', 'school_class_id', 'status'], 'curriculum_assessment_lookup');
        });
        Schema::create('curriculum_scores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('assessment_id')->constrained('curriculum_assessments')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained();
            $t->json('scores');
            $t->decimal('total', 10, 4);
            $t->decimal('maximum', 10, 4);
            $t->decimal('percentage', 8, 4);
            $t->text('feedback');
            $t->json('snapshot')->nullable();
            $t->foreignId('recorded_by')->constrained('users');
            $t->timestamps();
            $t->unique(['assessment_id', 'student_id']);
        });
        Schema::create('curriculum_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('assessment_id')->constrained('curriculum_assessments');
            $t->foreignId('student_id')->constrained();
            $t->string('path');
            $t->string('filename');
            $t->string('mime', 100);
            $t->unsignedBigInteger('size');
            $t->string('method', 30);
            $t->text('reflection')->nullable();
            $t->foreignId('uploaded_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('curriculum_official_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->foreignId('student_id')->constrained();
            $t->foreignId('subject_id')->nullable()->constrained();
            $t->string('component', 20);
            $t->unsignedSmallInteger('exam_year');
            $t->string('candidate_number', 80);
            $t->string('grade', 10);
            $t->string('reference');
            $t->foreignId('recorded_by')->constrained('users');
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('curriculum_combinations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('profile_id')->constrained('curriculum_profiles');
            $t->string('name');
            $t->json('principal_ids');
            $t->json('subsidiary_ids');
            $t->string('source_url', 1000);
            $t->timestamps();
        });
        Schema::create('curriculum_combination_choices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('combination_id')->constrained('curriculum_combinations');
            $t->foreignId('binding_id')->unique()->constrained('curriculum_bindings');
            $t->foreignId('selected_by')->constrained('users');
            $t->timestamps();
        });
        Schema::table('exams', fn (Blueprint $t) => $t->json('grading_snapshot')->nullable());
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $t) => $t->dropColumn('grading_snapshot'));
        foreach (['curriculum_combination_choices', 'curriculum_combinations', 'curriculum_official_results', 'curriculum_evidence', 'curriculum_scores', 'curriculum_assessments', 'curriculum_projects', 'curriculum_outcomes', 'curriculum_bindings', 'curriculum_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
