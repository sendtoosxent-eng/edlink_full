<?php

namespace App\Services\Curriculum;

use App\Models\AttendanceRecord;
use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Evidence;
use App\Models\Curriculum\OfficialResult;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\Project;
use App\Models\Curriculum\ReportReview;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\StudentSubjectSelectionService;
use App\Support\TeacherAcademicScope;
use Illuminate\Support\Facades\DB;

class Reports
{
    public function learner(Student $student, Term $term, ?int $reviewId = null): array
    {
        $user = Access::learner($student, $term->id);
        abort_unless((int) $term->school_id === (int) $user->school_id, 404);

        if (in_array($user->role, ['student', 'parent'], true)) {
            $feeRequired = SchoolSetting::where(['school_id' => $user->school_id, 'key' => 'results_fee_clearance_required'])->value('value') === 'enabled';
            abort_if($feeRequired && $student->balance($term) > 0, 403, 'Fee clearance is required before viewing this report.');
        }

        return $this->data($student, $term, $user, $reviewId);
    }

    public function data(Student $student, Term $term, ?User $viewer = null, ?int $reviewId = null, bool $usePublishedReport = true): array
    {
        $binding = Binding::where(['school_id' => $student->school_id, 'student_id' => $student->id, 'term_id' => $term->id])->firstOrFail();
        $profile = Profile::where('school_id', $student->school_id)->findOrFail($binding->profile_id);
        $assessments = Assessment::with(['subject', 'scores' => fn ($q) => $q->where('student_id', $student->id)])
            ->where('school_id', $student->school_id)->where('profile_id', $profile->id)->where('term_id', $term->id)
            ->where('status', 'published')->whereJsonContains('roster', $student->id)->orderBy('starts_at')->get();
        if ($viewer && TeacherAcademicScope::isTeacher($viewer) && ! Access::allows($viewer, 'manage') && ! TeacherAcademicScope::classIds($viewer)->contains($binding->school_class_id)) {
            $subjects = TeacherAcademicScope::subjectAssignments($viewer, $term->id)->where('school_class_id', $binding->school_class_id)->pluck('subject_id');
            $assessments = $assessments->whereIn('subject_id', $subjects);
        }
        $rows = [];
        foreach ($assessments->whereNotNull('subject_id')->groupBy('subject_id') as $subjectId => $items) {
            $components = [];
            $attempts = [];
            foreach ($items as $a) {
                if ($a->kind === 'integrated_project') {
                    continue;
                }
                $score = $a->scores->first();
                if (! $score || ! $score->snapshot) {
                    continue;
                }
                $components[$a->kind][] = (float) $score->percentage;
                $attempts[] = ['title' => $score->snapshot['title'], 'kind' => $a->kind, 'score' => (float) $score->total, 'maximum' => (float) $score->maximum,
                    'percentage' => (float) $score->percentage, 'grade' => $score->snapshot['grade'], 'feedback' => $score->feedback,
                    'outcomes' => $score->snapshot['outcomes'], 'assessment_id' => $a->id,
                    'competencies' => $this->competencies($score->snapshot), 'generic_skills' => $score->snapshot['generic_skills'] ?? '',
                    'values_comment' => $score->snapshot['values_comment'] ?? '', 'question_scores' => $score->snapshot['question_scores'] ?? [],
                    'constructs' => $score->snapshot['constructs'] ?? [], 'advanced_subject' => $score->snapshot['advanced_subject'] ?? null];
            }
            if (! $attempts) {
                continue;
            }
            $aggregate = $profile->framework === 'uace_aligned'
                ? ['percentage' => null, 'complete' => false, 'reason' => 'Aligned A-Level reports use verified construct weights, independently from lower-secondary percentage grading.']
                : Engine::internal($components, $items->first()->policy_snapshot);
            $rows[] = ['subject_id' => $subjectId, 'subject' => $items->first()->subject->name, 'components' => $components, 'attempts' => $attempts,
                'internal' => $aggregate, 'grade' => Engine::grade($aggregate['percentage'], $items->first()->policy_snapshot)];
        }
        $offered = Subject::where('school_id', $student->school_id)
            ->whereIn('id', DB::table('class_subjects')->where(['school_id' => $student->school_id, 'school_class_id' => $binding->school_class_id, 'term_id' => $term->id])->select('subject_id'))->get();
        $reportClass = SchoolClass::where('school_id', $student->school_id)->findOrFail($binding->school_class_id);
        foreach ($offered as $subject) {
            if ($viewer && TeacherAcademicScope::isTeacher($viewer) && ! Access::allows($viewer, 'manage') && ! TeacherAcademicScope::classIds($viewer)->contains($binding->school_class_id)
                && ! TeacherAcademicScope::subjectAssignments($viewer, $term->id)->where('school_class_id', $binding->school_class_id)->contains('subject_id', $subject->id)) {
                continue;
            }
            $eligible = Student::where('school_id', $student->school_id)->whereKey($student->id);
            StudentSubjectSelectionService::constrainStudentsForSubject($eligible, $reportClass, $term->id, $subject->id);
            if ($eligible->exists() && ! collect($rows)->contains('subject_id', $subject->id)) {
                $rows[] = ['subject_id' => $subject->id, 'subject' => $subject->name, 'components' => [], 'attempts' => [],
                    'internal' => ['percentage' => null, 'complete' => false, 'reason' => 'No published assessment evidence for this offered subject.'],
                    'grade' => ['grade' => 'Incomplete', 'descriptor' => 'Assessment evidence is missing.']];
            }
        }
        $projects = Project::where('school_id', $student->school_id)->whereJsonContains('student_ids', $student->id)
            ->whereIn('profile_id', Profile::where('school_id', $student->school_id)->where('cohort', $profile->cohort)->pluck('id'))->get();
        $projectReports = $projects->map(function ($project) use ($student) {
            $phases = Assessment::with(['scores' => fn ($q) => $q->where('student_id', $student->id)])
                ->where('school_id', $student->school_id)->where('project_id', $project->id)->where('status', 'published')->get()
                ->map(fn ($a) => ['title' => $a->title, 'phase' => $a->project_phase, 'score' => $a->scores->first()?->only(['total', 'maximum', 'percentage', 'feedback', 'snapshot'])])->filter(fn ($a) => $a['score'])->values();

            return ['project' => $project, 'phases' => $phases, 'missing' => array_values(array_diff(['planning', 'implementation', 'reporting', 'dissemination'], $phases->pluck('phase')->all()))];
        });
        $reportReview = ReportReview::where(['school_id' => $student->school_id, 'binding_id' => $binding->id, 'status' => 'published'])->when($reviewId, fn ($q) => $q->whereKey($reviewId))->latest('id')->first();
        if (! $usePublishedReport) {
            $reportReview = null;
        }
        if ($reviewId) {
            abort_unless($reportReview, 404);
        }
        // A teacher limited to particular subjects must not receive another subject's report snapshot.
        if ($viewer && TeacherAcademicScope::isTeacher($viewer) && ! Access::allows($viewer, 'manage') && ! TeacherAcademicScope::classIds($viewer)->contains($binding->school_class_id)) {
            $reportReview = null;
        }
        if ($reportReview && isset($reportReview->content['term_evidence'])) {
            $rows = $reportReview->content['term_evidence'];
        }
        if ($reportReview && isset($reportReview->content['project_reports'])) {
            $projectReports = collect($reportReview->content['project_reports'])->map(fn ($row) => [
                'project' => (new Project)->newFromBuilder($row['project']), 'phases' => collect($row['phases']), 'missing' => $row['missing'],
            ]);
        }
        $annual = $reportReview?->content['annual'] ?? [];
        $advancedResults = $reportReview?->content['advanced'] ?? [];
        $ranking = false;
        $checklistReports = $reportReview?->content['checklists'] ?? [];

        $official = OfficialResult::where('school_id', $student->school_id)->where('student_id', $student->id)->where('profile_id', $profile->id)->whereNotNull('verified_at')->get();
        if ($reportReview && isset($reportReview->content['official_records'])) {
            $official = collect($reportReview->content['official_records'])->map(fn ($record) => (new OfficialResult)->newFromBuilder($record));
        }
        $evidence = Evidence::where('school_id', $student->school_id)->where('student_id', $student->id)->whereIn('assessment_id', $assessments->pluck('id'))->get();
        $attendance = AttendanceRecord::where(['school_id' => $student->school_id, 'student_id' => $student->id, 'term_id' => $term->id])->where('session_key', 'daily')->get();

        return compact('student', 'term', 'binding', 'profile', 'rows', 'projectReports', 'official', 'evidence', 'reportReview', 'annual', 'ranking', 'checklistReports', 'advancedResults') + [
            'school' => $student->school, 'attendance_present' => $reportReview?->content['attendance_present'] ?? $attendance->whereIn('status', ['present', 'late'])->count(), 'attendance_total' => $reportReview?->content['attendance_total'] ?? $attendance->count(),
            'official_descriptors' => config('secondary-curriculum.frameworks.'.$profile->framework.'.official_grades', []),
            'notice' => 'School progress report. Internal assessment results are not official UNEB grades or certificates.'];
    }

    private function competencies(array $snapshot): array
    {
        $policy = $snapshot['policy']['contexts']['lower_secondary_term'] ?? null;
        if (! $policy) {
            return [];
        }
        $groups = collect($snapshot['outcomes'])->groupBy('competency');
        $results = [];
        foreach ($groups as $competency => $outcomes) {
            $calculation = Calculations::competency($outcomes->pluck('id')->all(), $snapshot['outcome_scores'] ?? [], $policy);
            $results[] = ['competency' => $competency, 'outcomes' => $outcomes->all(), 'calculation' => $calculation];
        }

        return $results;
    }
}
