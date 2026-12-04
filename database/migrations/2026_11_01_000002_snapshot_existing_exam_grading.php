<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('exams')->whereNull('grading_snapshot')->orderBy('id')->chunkById(200, function ($exams) {
            foreach ($exams as $exam) {
                $stage = DB::table('school_classes')->where('id', $exam->school_class_id)->value('education_stage');
                $bands = DB::table('grading_scales')->where('school_id', $exam->school_id)->where('education_stage', $stage)->orderByDesc('minimum_percentage')->get(['minimum_percentage', 'maximum_percentage', 'grade', 'aggregate_points', 'remark'])->toArray();
                DB::table('exams')->where('id', $exam->id)->update(['grading_snapshot' => json_encode(['framework' => 'legacy', 'stage' => $stage, 'captured_at' => now()->toIso8601String(), 'bands' => $bands], JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        // Retain grading snapshots; dropping the curriculum schema removes the column.
    }
};
