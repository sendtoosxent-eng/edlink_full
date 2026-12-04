<?php

namespace App\Services\Curriculum;

use App\Models\AuditLog;
use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\CalculationRun;
use App\Models\Curriculum\ChecklistRecord;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\ReportReview;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReportingWorkflow
{
    public function annual(Binding $binding, int $subjectId, array $requiredAssessmentIds, array $rule, int $summativeAssessmentId): CalculationRun
    {
        $user = Access::reportBinding($binding);
        abort_unless(Access::allows($user, 'approve'), 403);
        $profile = Profile::where('school_id', $user->school_id)->findOrFail($binding->profile_id);
        Subject::where('school_id', $user->school_id)->findOrFail($subjectId);
        if ($profile->framework !== 'uce_cbc') {
            Engine::fail('The NCDC lower-secondary annual template is not an A-Level or legacy policy.');
        }
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        if (! $term->isOpen() || $term->isLocked()) {
            Engine::fail('Annual calculations require an open, unlocked report term.');
        }
        if ((int) $term->term_number !== 3) {
            Engine::fail('NCDC end-of-year reporting requires the final (third) school term.');
        }
        $suite = $profile->policy['contexts']['lower_secondary_end_of_year'] ?? null;
        if (! $suite) {
            Engine::fail('This historical curriculum has no annual policy snapshot. Create a new policy version before using the template.');
        }
        $ids = array_map('intval', $requiredAssessmentIds);
        $rule = array_merge($rule, ['approved_by' => $user->id, 'school_id' => $user->school_id, 'student_id' => $binding->student_id,
            'subject_id' => $subjectId, 'academic_year' => $profile->academic_year, 'allowed_sources' => ['aoi', 'ca']]);
        $records = [];
        $assessments = Assessment::with(['term', 'scores' => fn ($q) => $q->where('student_id', $binding->student_id)])
            ->where('school_id', $user->school_id)->whereIn('id', $ids)->get();
        foreach ($assessments as $a) {
            if ((int) $a->subject_id !== $subjectId || (int) $a->term->year !== (int) $profile->academic_year
                || (int) $a->profile_id !== (int) $profile->id || ! in_array((int) $binding->student_id, $a->roster, true)) {
                Engine::fail('Annual formative evidence must use this learner, subject, curriculum version and year.');
            }
            $score = $a->scores->first();
            if ($score && $score->snapshot && $a->status === 'published') {
                $records[] = ['id' => $a->id, 'school_id' => $a->school_id, 'student_id' => $binding->student_id,
                    'subject_id' => $a->subject_id, 'academic_year' => $a->term->year, 'kind' => $a->kind, 'status' => $a->status,
                    'score' => (float) $score->total, 'maximum' => (float) $score->maximum,
                    'reference' => 'assessment:'.$a->id.'/score:'.$score->id, 'revision' => $score->snapshot['revision'] ?? $score->revision,
                    'term_id' => $a->term_id, 'policy' => $score->snapshot['policy']];
            }
        }
        $formative = Calculations::continuous($records, $ids, $rule);
        $summative = Assessment::with(['term', 'scores' => fn ($q) => $q->where('student_id', $binding->student_id)])
            ->where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'subject_id' => $subjectId, 'kind' => 'annual_exam'])
            ->findOrFail($summativeAssessmentId);
        if ((int) $summative->term->year !== (int) $profile->academic_year || (int) $summative->term->term_number !== 3 || ! in_array((int) $binding->student_id, $summative->roster, true)) {
            Engine::fail('Summative evidence must belong to the same learner and school year.');
        }
        $mark = $summative->status === 'published' ? $summative->scores->first() : null;
        $summativeScore = $mark?->snapshot ? (float) $mark->total / (float) $mark->maximum * 80 : null;
        $annual = Calculations::annual($formative['score'] === null ? null : $formative['score'] * 0.2, $summativeScore, $suite);
        $annual['formative_trace'] = $formative;
        $annual['summative_trace'] = $mark?->snapshot ? ['assessment_id' => $summative->id, 'score_id' => $mark->id, 'revision' => $mark->snapshot['revision'] ?? $mark->revision,
            'raw_score' => $mark->total, 'maximum' => $mark->maximum, 'conversion' => 'raw_score / maximum * 80'] : ['assessment_id' => $summative->id, 'status' => 'missing_published_evidence'];
        $run = CalculationRun::create(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'subject_id' => $subjectId,
            'context' => 'lower_secondary_end_of_year', 'calculation' => $annual, 'recorded_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.annual.calculated', $run);

        return $run;
    }

    public function advanced(Binding $binding, int $subjectId, array $assessmentIds): CalculationRun
    {
        $user = Access::reportBinding($binding);
        abort_unless(Access::allows($user, 'approve'), 403);
        $profile = Profile::where('school_id', $user->school_id)->findOrFail($binding->profile_id);
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        Subject::where('school_id', $user->school_id)->findOrFail($subjectId);
        if ($profile->framework !== 'uace_aligned' || ! $term->isOpen() || $term->isLocked()) {
            Engine::fail('Construct aggregation requires an aligned A-Level curriculum and an open term.');
        }
        $ids = array_map('intval', $assessmentIds);
        if (! $ids || count($ids) !== count(array_unique($ids))) {
            Engine::fail('Select each required assessment paper once.');
        }
        $assessments = Assessment::with(['scores' => fn ($q) => $q->where('student_id', $binding->student_id)])
            ->where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'term_id' => $term->id, 'subject_id' => $subjectId])
            ->whereIn('id', $ids)->get();
        if ($assessments->count() !== count($ids)) {
            Engine::fail('Every paper must belong to this school, curriculum, subject and term.');
        }
        $required = [];
        $groups = [];
        $trace = [];
        $missing = [];
        foreach ($assessments as $assessment) {
            $required = array_unique(array_merge($required, $assessment->policy_snapshot['required_construct_ids'] ?? []));
            $score = $assessment->scores->first();
            if ($assessment->status !== 'published' || ! $score?->snapshot || ! in_array((int) $binding->student_id, $assessment->roster, true)) {
                $missing[] = 'assessment:'.$assessment->id;

                continue;
            }
            foreach ($score->snapshot['constructs'] ?? [] as $construct) {
                $id = $construct['id'];
                if (isset($groups[$id]) && $groups[$id]['bands'] !== $construct['bands']) {
                    Engine::fail('Selected papers contain different grading versions for the same construct. Obtain a reviewed common policy.');
                }
                if (! isset($groups[$id])) {
                    $groups[$id] = $construct;
                } else {
                    $groups[$id]['raw_score'] += $construct['raw_score'];
                    $groups[$id]['maximum'] += $construct['maximum'];
                }
            }
            $trace[] = ['assessment_id' => $assessment->id, 'score_id' => $score->id, 'revision' => $score->snapshot['revision'] ?? $score->revision,
                'constructs' => $score->snapshot['constructs'] ?? []];
        }
        foreach (array_diff($required, array_keys($groups)) as $id) {
            $missing[] = 'construct:'.$id;
        }
        if (! $required) {
            $missing[] = 'verified_subject_constructs';
        }
        foreach ($groups as &$construct) {
            $construct['achievement_weight'] = null;
            $construct['descriptor'] = 'Combined construct score needs reviewed bands for the selected papers.';
            $maximum = max(array_column($construct['bands'], 'maximum'));
            if (abs($maximum - $construct['maximum']) > 0.00001) {
                continue;
            }
            foreach ($construct['bands'] as $band) {
                if ($construct['raw_score'] >= $band['minimum'] && $construct['raw_score'] <= $band['maximum']) {
                    $construct['achievement_weight'] = (int) $band['weight'];
                    $construct['descriptor'] = $band['descriptor'];
                    break;
                }
            }
        }
        unset($construct);
        $result = $missing ? ['grade' => 'Incomplete', 'average_weight' => null, 'reason' => 'Required papers or subject constructs are missing.']
            : AdvancedEngine::subject(array_column($groups, 'achievement_weight'));
        $status = $missing ? 'incomplete' : ($result['average_weight'] === null || $result['grade'] === 'Review required' ? 'review_required' : 'complete');
        $calculation = ['score' => $result['average_weight'], 'achievement' => ['status' => $status, 'grade' => $result['grade'], 'descriptor' => $result['reason']],
            'constructs' => array_values($groups), 'missing' => $missing, 'trace' => $trace, 'required_assessment_ids' => $ids,
            'method' => 'sum_raw_evidence_per_construct_then_mean_verified_construct_weights',
            'policy' => $profile->policy['contexts']['aligned_advanced_secondary'] ?? PolicyCatalog::get('ncdc_advanced_2026_v1')];
        $run = CalculationRun::create(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'subject_id' => $subjectId,
            'context' => 'aligned_advanced_secondary', 'calculation' => $calculation, 'recorded_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.advanced.calculated', $run);

        return $run;
    }

    public function draft(Binding $binding, array $content): ReportReview
    {
        $user = Access::reportBinding($binding);
        abort_unless(Access::allows($user, 'approve'), 403);
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        if (! $term->isOpen() || $term->isLocked()) {
            Engine::fail('Report review requires an open, unlocked term.');
        }
        Validator::make($content, ['class_teacher' => 'required|string|max:5000', 'head_teacher' => 'required|string|max:5000',
            'games_clubs' => 'nullable|string|max:5000', 'annual_run_ids' => 'present|array', 'annual_run_ids.*' => 'integer|distinct'])->validate();
        $runs = CalculationRun::where(['school_id' => $user->school_id, 'binding_id' => $binding->id])->whereIn('id', $content['annual_run_ids'])->get();
        if ($runs->count() !== count($content['annual_run_ids']) || $runs->pluck('subject_id')->unique()->count() !== $runs->count()) {
            Engine::fail('Select exactly one annual calculation per subject from this learner’s report term.');
        }
        foreach ($runs as $run) {
            if ($run->calculation['achievement']['status'] !== 'complete') {
                Engine::fail('Resolve incomplete or review-required annual calculations before publishing grades.');
            }
        }
        // Snapshot both the calculations and the published term evidence, retaining historical reports.
        $content['advanced'] = $runs->where('context', 'aligned_advanced_secondary')->map(fn ($r) => ['subject_id' => $r->subject_id, 'run_id' => $r->id, 'calculation' => $r->calculation])->values()->all();
        $content['annual'] = $runs->where('context', 'lower_secondary_end_of_year')->map(fn ($r) => ['subject_id' => $r->subject_id, 'run_id' => $r->id, 'calculation' => $r->calculation])->all();
        $data = app(Reports::class)->data(Student::where('school_id', $user->school_id)->findOrFail($binding->student_id), $term, null, null, false);
        $content['term_evidence'] = $data['rows'];
        $content['attendance_present'] = $data['attendance_present'];
        $content['attendance_total'] = $data['attendance_total'];
        $content['project_reports'] = $data['projectReports']->map(fn ($row) => [
            'project' => $row['project']->only(['id', 'title', 'theme', 'start_year', 'end_year', 'source_url']),
            'phases' => collect($row['phases'])->all(), 'missing' => $row['missing'],
        ])->all();
        $content['official_records'] = $data['official']->map(fn ($record) => $record->only([
            'id', 'school_id', 'profile_id', 'student_id', 'subject_id', 'component', 'exam_year', 'candidate_number', 'grade', 'reference', 'verified_by', 'verified_at',
        ]))->all();
        $content['checklists'] = ChecklistRecord::where(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'status' => 'approved'])
            ->get()->map(fn ($record) => $record->only(['id', 'subject_id', 'template_key', 'template_snapshot', 'counts', 'evidence_reference', 'approved_by', 'approved_at']))->all();
        $review = ReportReview::create(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'context' => ! empty($content['annual']) ? 'annual' : (! empty($content['advanced']) ? 'advanced' : 'term'),
            'content' => $content, 'recorded_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.report.drafted', $review);

        return $review;
    }

    public function publish(ReportReview $review): void
    {
        $user = Access::school($review);
        abort_unless(Access::allows($user, 'publish'), 403);
        DB::transaction(function () use ($review, $user) {
            $r = ReportReview::lockForUpdate()->findOrFail($review->id);
            $binding = Binding::where('school_id', $user->school_id)->findOrFail($r->binding_id);
            Access::reportBinding($binding);
            $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
            if ($r->status !== 'draft' || (int) $r->recorded_by === (int) $user->id || ! $term->isOpen() || $term->isLocked()) {
                Engine::fail('A different authorized officer must publish a draft report in an open term.');
            }
            $r->update(['status' => 'published', 'approved_by' => $user->id, 'published_at' => now()]);
            AuditLog::record($user->school_id, 'curriculum.report.published', $r);
        });
    }
}
