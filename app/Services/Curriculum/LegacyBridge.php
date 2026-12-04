<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Profile;
use App\Models\Exam;
use App\Models\GradingScale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class LegacyBridge
{
    public static function snapshot(Exam $exam): array
    {
        $stage = $exam->schoolClass?->education_stage;

        return ['framework' => 'legacy', 'captured_at' => now()->toIso8601String(), 'stage' => $stage,
            'bands' => GradingScale::where('school_id', $exam->school_id)->where('education_stage', $stage)->orderByDesc('minimum_percentage')
                ->get(['minimum_percentage', 'maximum_percentage', 'grade', 'aggregate_points', 'remark'])->toArray()];
    }

    public static function examBands(Exam $exam): Collection
    {
        if ($exam->grading_snapshot !== null) {
            return collect($exam->grading_snapshot['bands'] ?? [])->map(fn ($band) => (object) $band);
        }

        return GradingScale::where('school_id', $exam->school_id)->where('education_stage', $exam->schoolClass->education_stage)->orderByDesc('minimum_percentage')->get();
    }

    public static function guardNewExam(Exam $exam): void
    {
        if (! Schema::hasTable('curriculum_bindings')) {
            return;
        }
        $profiles = Profile::whereIn('id', Binding::where(['school_id' => $exam->school_id, 'term_id' => $exam->term_id, 'school_class_id' => $exam->school_class_id])->pluck('profile_id'))->pluck('framework');
        if ($profiles->intersect(['uce_cbc', 'uace_aligned'])->isNotEmpty()) {
            Engine::fail('This class has competency-based curriculum bindings. Create and mark its assessment in Secondary curriculum so rubrics and cohort rules are retained.');
        }
    }
}
