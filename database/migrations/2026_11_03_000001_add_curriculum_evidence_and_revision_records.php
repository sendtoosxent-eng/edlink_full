<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curriculum_scores', function (Blueprint $t) {
            $t->unsignedInteger('revision')->default(1);
            $t->json('outcome_scores')->nullable();
            $t->text('generic_skills')->nullable();
            $t->text('values_comment')->nullable();
        });
        Schema::create('curriculum_mark_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('score_id')->constrained('curriculum_scores');
            $t->unsignedInteger('revision');
            $t->string('action', 30);
            $t->json('before')->nullable();
            $t->json('after');
            $t->text('reason');
            $t->foreignId('actor_id')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['score_id', 'revision']);
        });
        Schema::create('curriculum_report_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('binding_id')->constrained('curriculum_bindings');
            $t->string('context', 40);
            $t->json('content');
            $t->string('status', 20)->default('draft');
            $t->foreignId('recorded_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'binding_id', 'context']);
        });
        Schema::create('curriculum_calculation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('binding_id')->constrained('curriculum_bindings');
            $t->foreignId('subject_id')->constrained();
            $t->string('context', 40);
            $t->json('calculation');
            $t->foreignId('recorded_by')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['curriculum_calculation_runs', 'curriculum_report_reviews', 'curriculum_mark_revisions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('curriculum_scores', fn (Blueprint $t) => $t->dropColumn(['revision', 'outcome_scores', 'generic_skills', 'values_comment']));
    }
};
