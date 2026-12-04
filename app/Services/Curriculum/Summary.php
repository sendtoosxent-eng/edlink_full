<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Profile;
use App\Models\Student;
use App\Models\Term;
use App\Services\StageAssessmentCalculator;
use App\Services\StageReportSettings;
use Illuminate\Support\Facades\Schema;

class Summary
{
    public static function applies(Student $student, Term $term): bool
    {
        return Schema::hasTable('curriculum_bindings') && Binding::where(['school_id' => $student->school_id, 'student_id' => $student->id, 'term_id' => $term->id])
            ->whereIn('profile_id', Profile::where('school_id', $student->school_id)->whereIn('framework', ['uce_cbc', 'uace_aligned'])->select('id'))->exists();
    }

    public static function student(Student $student, Term $term): array
    {
        $data = app(Reports::class)->data($student, $term);
        $settings = StageReportSettings::get($student->school_id, $data['profile']->stage);
        $settings['show_points'] = false;
        $settings['show_position'] = false;
        $marks = collect($data['rows'])->map(fn ($row) => ['subject_id' => $row['subject_id'], 'subject' => $row['subject'],
            'score' => $row['internal']['percentage'] ?? null, 'maximum' => 100, 'percentage' => $row['internal']['percentage'] ?? null, 'weighting' => 1,
            'incomplete' => ! $row['internal']['complete'], 'grade' => $row['grade']['grade'], 'points' => null, 'comment' => $row['internal']['reason'],
            'assessments' => collect($row['attempts'])->map(fn ($a) => ['exam_id' => 'cbc-'.$a['assessment_id'], 'name' => $a['title'], 'score' => $a['score'], 'maximum' => $a['maximum'], 'percentage' => $a['percentage'], 'weighting' => 1])]);
        $completed = $marks->reject('incomplete');

        return ['settings' => $settings, 'marks' => $marks, 'average' => $completed->isEmpty() ? null : StageAssessmentCalculator::weightedAverage($completed),
            'class' => $student->enrolments()->with('schoolClass')->where('term_id', $term->id)->first()?->schoolClass ?? $student->schoolClass,
            'scales' => collect(), 'examColumns' => $marks->flatMap(fn ($m) => $m['assessments'])->unique('exam_id')->values(),
            'stage' => $data['profile']->stage, 'scale_configured' => ! empty($data['profile']->policy['bands']), 'passed' => false, 'aggregate' => 0,
            'attendance_present' => $data['attendance_present'], 'attendance_total' => $data['attendance_total'],
            'fees' => ['due' => $student->totalDue($term), 'paid' => $student->totalPaid($term), 'balance' => $student->balance($term)],
            'promotion' => null, 'promotion_statement' => 'Competency-based progression requires an authorized school review.',
            'teacher_remarks' => 'Published competency evidence is reported using the cohort curriculum. No official UNEB award or automatic promotion is inferred.'];
    }
}
