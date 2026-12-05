<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lesson_cover_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_absence_report_id')->unique()->constrained('lesson_absence_reports')->cascadeOnDelete();
            $table->foreignId('timetable_slot_id')->constrained('timetable_slots')->cascadeOnDelete();
            $table->foreignId('original_teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('replacement_teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->date('lesson_date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['timetable_slot_id', 'lesson_date']);
            $table->index(['school_id', 'lesson_date', 'replacement_teacher_id', 'status'], 'lesson_cover_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_cover_assignments');
    }
};
