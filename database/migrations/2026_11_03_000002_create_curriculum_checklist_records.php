<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_checklist_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('binding_id')->constrained('curriculum_bindings');
            $t->foreignId('subject_id')->nullable()->constrained();
            $t->string('template_key', 100);
            $t->json('template_snapshot');
            $t->json('observations');
            $t->json('counts');
            $t->text('evidence_reference');
            $t->string('status', 20)->default('draft');
            $t->foreignId('recorded_by')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('curriculum_transfer_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained();
            $t->foreignId('binding_id')->constrained('curriculum_bindings');
            $t->string('origin_school');
            $t->unsignedSmallInteger('academic_year');
            $t->text('school_record_reference');
            $t->text('uneb_submission_reference')->nullable();
            $t->foreignId('recorded_by')->constrained('users');
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_transfer_evidence');
        Schema::dropIfExists('curriculum_checklist_records');
    }
};
