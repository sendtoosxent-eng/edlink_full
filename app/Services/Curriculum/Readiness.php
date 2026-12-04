<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\ChecklistRecord;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\TransferEvidence;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Services\StudentSubjectSelectionService;
use Illuminate\Support\Facades\DB;

class Readiness
{
    public function learner(Binding $binding): array
    {
        $user = Access::reportBinding($binding);
        Access::learner(Student::where('school_id', $user->school_id)->findOrFail($binding->student_id), $binding->term_id);
        abort_unless(Access::allows($user, 'approve') || Access::allows($user, 'manage'), 403);
        $profile = Profile::where('school_id', $user->school_id)->findOrFail($binding->profile_id);
        $class = SchoolClass::where('school_id', $user->school_id)->findOrFail($binding->school_class_id);
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        if ($profile->framework !== 'uce_cbc' || ! in_array((int) $class->sort_order, [3, 4], true)) {
            return ['status' => 'not_applicable', 'issues' => [], 'notice' => 'UNEB S3–S4 readiness checks do not apply to this cohort.'];
        }
        $subjects = DB::table('class_subjects')->where(['school_id' => $user->school_id, 'term_id' => $term->id, 'school_class_id' => $class->id])->pluck('subject_id');
        $issues = [];
        if ($subjects->isEmpty()) {
            $issues[] = 'No offered subjects are configured for this class and term.';
        }
        foreach ($subjects as $subjectId) {
            $eligible = Student::where('school_id', $user->school_id)->whereKey($binding->student_id);
            StudentSubjectSelectionService::constrainStudentsForSubject($eligible, $class, $term->id, $subjectId);
            if (! $eligible->exists()) {
                continue;
            }
            $subjectName = DB::table('subjects')->where('school_id', $user->school_id)->where('id', $subjectId)->value('name');
            $approved = ChecklistRecord::where(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'subject_id' => $subjectId, 'status' => 'approved'])->latest('id')->get()->unique('template_key');
            if ($approved->isEmpty() || $approved->contains(fn ($r) => collect($r->counts)->sum('not_assessed') > 0)) {
                $issues[] = $subjectName.': approved subject observation achievement is missing or partially unassessed.';
            }
            $aoi = Assessment::with(['scores' => fn ($q) => $q->where('student_id', $binding->student_id)])
                ->where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'term_id' => $term->id, 'subject_id' => $subjectId, 'kind' => 'aoi', 'status' => 'published'])
                ->whereJsonContains('roster', (int) $binding->student_id)->get();
            if ($aoi->isEmpty() || ! $aoi->contains(fn ($a) => $a->scores->first()?->snapshot !== null)) {
                $issues[] = $subjectName.': published AOI achievement is missing for the selected term.';
            }
        }
        // This is a local completion check. It cannot establish receipt of scores by UNEB.
        $phase = (int) $class->sort_order === 3 ? ((int) $term->term_number <= 2 ? 'planning' : 'implementation')
            : ((int) $term->term_number === 1 ? 'implementation' : 'reporting');
        $phases = [$phase];
        if ((int) $class->sort_order === 4 && (int) $term->term_number >= 2) {
            $phases[] = 'dissemination';
        }
        $cohortBindings = Binding::where(['school_id' => $user->school_id, 'student_id' => $binding->student_id])
            ->whereIn('profile_id', Profile::where('school_id', $user->school_id)->where('cohort', $profile->cohort)->select('id'))->pluck('id');
        foreach ($phases as $requiredPhase) {
            $records = ChecklistRecord::where(['school_id' => $user->school_id, 'status' => 'approved'])->whereIn('binding_id', $cohortBindings)->whereNull('subject_id')->latest('id')->get();
            $latest = $records->first(fn ($r) => ($r->template_snapshot['phase'] ?? null) === $requiredPhase);
            if (! $latest || collect($latest->counts)->sum('not_assessed') > 0) {
                $issues[] = 'Integrated project '.$requiredPhase.': approved checklist evidence is missing or partially unassessed. Use the checklist for the correct entry cohort.';
            }
        }
        if ((int) $class->sort_order === 4 && ! TransferEvidence::where(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'academic_year' => $term->year - 1])
            ->whereNotNull('verified_at')->whereNotNull('uneb_submission_reference')->where('uneb_submission_reference', '<>', '')->exists()) {
            $issues[] = 'Prior S3 assessment/submission reference has not been independently verified. Check the school’s UNEB/AMIS records, including transfer records.';
        }

        return ['status' => $issues ? 'incomplete' : 'locally_complete', 'issues' => $issues,
            'notice' => 'Local evidence readiness only. Verify completeness against UNEB analysis files and AMIS; Edlink does not confirm UNEB acceptance.',
            'source' => PolicyCatalog::source('uneb-ca-2026', '1–2'),
            'latest_circular' => PolicyCatalog::source('CircularonCandidateswithPartialCAscores', '1')];
    }
}
