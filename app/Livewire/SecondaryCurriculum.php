<?php

namespace App\Livewire;

use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\CalculationRun;
use App\Models\Curriculum\ChecklistRecord;
use App\Models\Curriculum\Construct;
use App\Models\Curriculum\Evidence;
use App\Models\Curriculum\MarkRevision;
use App\Models\Curriculum\OfficialResult;
use App\Models\Curriculum\Outcome;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\Project;
use App\Models\Curriculum\ReportReview;
use App\Models\Curriculum\TransferEvidence;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Curriculum\Access;
use App\Services\Curriculum\AdvancedWorkflow;
use App\Services\Curriculum\Checklists;
use App\Services\Curriculum\Engine;
use App\Services\Curriculum\Readiness;
use App\Services\Curriculum\ReportingWorkflow;
use App\Services\Curriculum\Reports;
use App\Services\Curriculum\TransferWorkflow;
use App\Services\Curriculum\Workflow;
use App\Support\TeacherAcademicScope;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class SecondaryCurriculum extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $schoolId;

    public string $tab = 'overview';

    public string $profileId = '';

    public string $assessmentId = '';

    public string $studentId = '';

    public string $termId = '';

    public array $profileForm = ['name' => '', 'framework' => 'uce_cbc', 'academic_year' => 2026, 'cohort' => '', 'source_url' => 'https://ereg.uneb.ac.ug/files/CASubmissionCircular.pdf'];

    public array $gradeBands = [];

    public array $componentWeights = [];

    public string $bandsJson = '[]';

    public string $weightsJson = '{}';

    public string $classId = '';

    public array $outcomeForm = ['subject_id' => '', 'senior' => 1, 'term_number' => 1, 'code' => '', 'topic' => '', 'outcome' => '', 'competency' => '', 'source_url' => ''];

    public array $assessmentForm = ['title' => '', 'subject_id' => '', 'kind' => 'aoi', 'instructions' => '', 'project_id' => '', 'project_phase' => '', 'starts_at' => '', 'ends_at' => '', 'venue' => '', 'paper_template' => ''];

    public array $outcomeIds = [];

    public array $rubricRows = [['key' => 'criterion_1', 'label' => '', 'maximum' => '', 'descriptor' => '']];

    public array $questionRows = [];

    public array $scores = [];

    public string $feedback = '';

    public string $reviewNote = '';

    public $upload;

    public $csvUpload;

    public string $evidenceMethod = 'product';

    public string $reflection = '';

    public array $projectForm = ['title' => '', 'theme' => '', 'source_url' => '', 'start_year' => 2026, 'end_year' => 2027];

    public array $projectMembers = [];

    public array $milestones = ['planning' => ['due' => '', 'description' => ''], 'implementation' => ['due' => '', 'description' => ''], 'reporting' => ['due' => '', 'description' => ''], 'dissemination' => ['due' => '', 'description' => '']];

    public array $officialForm = ['student_id' => '', 'subject_id' => '', 'component' => 'subject', 'exam_year' => 2026, 'candidate_number' => '', 'grade' => '', 'reference' => ''];

    public array $combinationForm = ['name' => '', 'principal_ids' => [], 'subsidiary_ids' => [], 'source_url' => ''];

    public string $combinationId = '';

    public string $statusMessage = '';

    public array $selectedQuestions = [];

    public array $constructForm = ['subject_id' => '', 'code' => '', 'title' => '', 'paper_number' => 1, 'source_url' => ''];

    public array $constructBands = [];

    public array $transferForm = ['origin_school' => '', 'academic_year' => '', 'school_record_reference' => '', 'uneb_submission_reference' => ''];

    public string $checklistKey = '';

    public string $reviewedPackKey = 'uneb_math_s3_t1_2026_v1';

    public string $checklistSubjectId = '';

    public array $checklistObservations = [];

    public string $checklistReference = '';

    public array $outcomeScores = [];

    public string $genericSkills = '';

    public string $valuesComment = '';

    public string $moderationReason = '';

    public int $markRevision = 0;

    public string $annualSubjectId = '';

    public array $formativeAssessmentIds = [];

    public string $summativeAssessmentId = '';

    public string $caMethod = 'mean_percentage';

    public string $caReference = '';

    public string $caVersion = '';

    public string $caRounding = 'none';

    public array $advancedAssessmentIds = [];

    public array $reportRunIds = [];

    public array $reportRemarks = ['class_teacher' => '', 'head_teacher' => '', 'games_clubs' => ''];

    public function mount(string $initialTab = 'overview'): void
    {
        $user = Access::actor();
        Access::requireSecondarySchool($user);
        $this->schoolId = $user->school_id;
        abort_unless(in_array($user->role, ['student', 'parent'], true) || Access::allows($user, 'view') || Access::allows($user, 'manage'), 403);
        $requestedTab = request()->query('tab', $initialTab);
        if (in_array($requestedTab, ['overview', 'profiles', 'outcomes', 'assessments', 'marking', 'projects', 'reports', 'official', 'combinations', 'checklists'], true)) {
            $this->tab = $requestedTab;
        }
        foreach (range(1, 5) as $weight) {
            $this->constructBands[] = ['minimum' => '', 'maximum' => '', 'weight' => $weight, 'descriptor' => ''];
        }
        $this->termId = (string) $user->school->currentTerm()?->id;
        $this->profileForm['academic_year'] = (int) now()->year;
        $this->projectForm['start_year'] = (int) now()->year;
        $this->projectForm['end_year'] = (int) now()->year + 1;
        $this->officialForm['exam_year'] = (int) now()->year;
        if (in_array($user->role, ['student', 'parent'], true)) {
            $this->tab = 'reports';
        }
    }

    private function actor()
    {
        $user = Access::actor();
        abort_unless((int) $user->school_id === $this->schoolId, 403, 'School changed. Reload this screen.');

        return $user;
    }

    private function profile(): Profile
    {
        $this->actor();

        return Profile::where('school_id', $this->schoolId)->findOrFail($this->profileId);
    }

    private function assessment(): Assessment
    {
        $this->actor();

        return Assessment::where('school_id', $this->schoolId)->findOrFail($this->assessmentId);
    }

    private function json(string $value): array
    {
        try {
            $array = json_decode($value, true, 50, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Engine::fail('Enter valid JSON in the advanced policy field.');
        }
        if (! is_array($array)) {
            Engine::fail('Policy value must be a JSON object or array.');
        }

        return $array;
    }

    public function updatedProfileFormFramework(): void
    {
        $this->componentWeights = [];
    }

    public function addGradeBand(): void
    {
        abort_unless(Access::allows($this->actor(), 'manage'), 403);
        if (count($this->gradeBands) < 20) {
            $this->gradeBands[] = ['minimum' => '', 'maximum' => '', 'grade' => '', 'descriptor' => ''];
        }
    }

    public function removeGradeBand(int $index): void
    {
        abort_unless(Access::allows($this->actor(), 'manage'), 403);
        unset($this->gradeBands[$index]);
        $this->gradeBands = array_values($this->gradeBands);
    }

    public function createProfile(): void
    {
        $this->actor();
        $weights = array_filter($this->componentWeights, fn ($weight) => $weight !== '' && $weight !== null);
        $profile = app(Workflow::class)->profile($this->profileForm + ['policy' => [
            'bands' => $this->gradeBands ?: $this->json($this->bandsJson),
            'internal_weights' => $weights ?: $this->json($this->weightsJson),
        ]]);
        $this->profileId = (string) $profile->id;
        $this->statusMessage = 'Curriculum version created. Bind a class cohort to begin. Existing results are unchanged.';
    }

    public function bindClass(): void
    {
        $count = app(Workflow::class)->bind($this->profile(), (int) $this->termId, (int) $this->classId);
        $this->statusMessage = $count.' learners assigned to this curriculum version for this term.';
    }

    public function addOutcome(): void
    {
        app(Workflow::class)->outcome($this->profile(), $this->outcomeForm);
        $this->statusMessage = 'Learning outcome added.';
        foreach (['code', 'topic', 'outcome', 'competency'] as $key) {
            $this->outcomeForm[$key] = '';
        }
    }

    public function importOutcomes(): void
    {
        $profile = $this->profile();
        abort_unless(Access::allows($this->actor(), 'manage'), 403);
        $this->validate(['csvUpload' => 'required|file|max:4096|mimes:csv,txt|extensions:csv,txt']);
        $count = app(Workflow::class)->importOutcomes($profile, file_get_contents($this->csvUpload->getRealPath()));
        $this->csvUpload = null;
        $this->statusMessage = $count.' outcomes imported. Source links retained.';
    }

    public function addCriterion(): void
    {
        abort_unless(Access::allows($this->actor(), 'assess'), 403);
        if (count($this->rubricRows) < 100) {
            $this->rubricRows[] = ['key' => 'criterion_'.(count($this->rubricRows) + 1), 'label' => '', 'maximum' => '', 'descriptor' => ''];
        }
    }

    public function addQuestion(): void
    {
        abort_unless(Access::allows($this->actor(), 'assess'), 403);
        if (count($this->questionRows) < 100) {
            $this->questionRows[] = ['scenario' => '', 'prompt' => '', 'outcome_ids' => [], 'criterion_keys' => []];
        }
    }

    public function createAssessment(): void
    {
        $profile = $this->profile();
        $form = array_map(fn ($v) => $v === '' ? null : $v, $this->assessmentForm);
        $assessment = app(Workflow::class)->assessment($profile, $form + ['term_id' => (int) $this->termId, 'school_class_id' => (int) $this->classId,
            'outcome_ids' => $this->outcomeIds, 'rubric' => $this->rubricRows, 'questions' => $this->questionRows]);
        $this->assessmentId = (string) $assessment->id;
        $this->tab = 'marking';
        $this->statusMessage = 'Assessment created with its own roster, policy and rubric.';
    }

    public function updatedAssessmentId(): void
    {
        $this->scores = [];
        $this->outcomeScores = [];
        $this->selectedQuestions = [];
        $this->genericSkills = '';
        $this->valuesComment = '';
        $this->markRevision = 0;
        $this->feedback = '';
        $this->studentId = '';
        $this->upload = null;
    }

    public function updatedStudentId(): void
    {
        $this->scores = [];
        $this->outcomeScores = [];
        $this->selectedQuestions = [];
        $this->genericSkills = '';
        $this->valuesComment = '';
        $this->markRevision = 0;
        $this->feedback = '';
        $this->upload = null;
        if ($this->assessmentId && $this->studentId && (Access::allows($this->actor(), 'assess') || Access::allows($this->actor(), 'approve')) && $this->tab === 'marking') {
            $a = $this->assessment();
            Access::assessment($a, 'view');
            $score = $a->scores()->where('student_id', $this->studentId)->first();
            $this->scores = $score?->scores ?? [];
            $this->feedback = $score?->feedback ?? '';
            $this->outcomeScores = $score?->outcome_scores ?? [];
            $this->selectedQuestions = $score?->selected_questions ?? [];
            $this->genericSkills = $score?->generic_skills ?? '';
            $this->valuesComment = $score?->values_comment ?? '';
            $this->markRevision = $score?->revision ?? 0;
        }
    }

    public function saveScore(): void
    {
        $a = $this->assessment();
        $score = app(Workflow::class)->mark($a, (int) $this->studentId, $this->scores, $this->feedback, $this->outcomeScores, $this->genericSkills, $this->valuesComment, $this->selectedQuestions);
        $this->markRevision = $score->revision;
        $this->statusMessage = 'Rubric scores and feedback saved.';
    }

    public function updatedSelectedQuestions(): void
    {
        if (! $this->assessmentId) {
            return;
        }
        $assessment = $this->assessment();
        Access::assessment($assessment, 'view');
        if (! ($assessment->policy_snapshot['paper_template'] ?? null)) {
            return;
        }
        $allowed = [];
        foreach ($assessment->questions as $index => $question) {
            if (in_array($index + 1, array_map('intval', $this->selectedQuestions), true)) {
                $allowed = array_merge($allowed, $question['criterion_keys']);
            }
        }
        $this->scores = array_intersect_key($this->scores, array_flip($allowed));
    }

    public function createConstruct(): void
    {
        app(AdvancedWorkflow::class)->construct($this->profile(), $this->constructForm + ['bands' => $this->constructBands]);
        $this->statusMessage = 'Verified construct bands saved. They will be frozen in new assessments.';
    }

    public function updatedChecklistKey(): void
    {
        $this->checklistObservations = [];
        $template = Checklists::templates()[$this->checklistKey] ?? null;
        foreach ($template['indicators'] ?? [] as $indicator) {
            $this->checklistObservations[$indicator['key']] = 'na';
        }
    }

    public function recordPriorEvidence(): void
    {
        app(TransferWorkflow::class)->record($this->reportBinding(), $this->transferForm);
        $this->statusMessage = 'Prior-school evidence recorded for independent verification.';
    }

    public function verifyPriorEvidence(int $id): void
    {
        $this->actor();
        app(TransferWorkflow::class)->verify(TransferEvidence::where('school_id', $this->schoolId)->findOrFail($id));
        $this->statusMessage = 'Prior-school evidence independently verified.';
    }

    public function recordChecklist(): void
    {
        $observations = [];
        foreach ($this->checklistObservations as $key => $value) {
            if (! in_array($value, ['na', 'yes', 'no'], true)) {
                Engine::fail('Choose a valid observation state.');
            }
            $observations[$key] = match ($value) {
                'yes' => true, 'no' => false, default => null
            };
        }
        app(Checklists::class)->record($this->reportBinding(), $this->checklistSubjectId ? (int) $this->checklistSubjectId : null,
            $this->checklistKey, $observations, $this->checklistReference);
        $this->statusMessage = 'Official checklist recorded for independent review.';
    }

    public function approveChecklist(int $id): void
    {
        $this->actor();
        app(Checklists::class)->approve(ChecklistRecord::where('school_id', $this->schoolId)->findOrFail($id));
        $this->statusMessage = 'Checklist independently approved.';
    }

    public function loadReviewedOutcomes(): void
    {
        $profile = $this->profile();
        $subject = Subject::where('school_id', $this->schoolId)->findOrFail($this->outcomeForm['subject_id']);
        $template = Checklists::templates()[$this->reviewedPackKey] ?? null;
        if (! $template || ($template['type'] ?? '') !== 'subject' || ($template['review_status'] ?? '') !== 'verified'
            || $profile->framework !== 'uce_cbc' || (int) $profile->academic_year !== (int) $template['academic_year']
            || ! in_array(strtolower(trim($subject->name)), $template['subject_names'], true)) {
            Engine::fail('Choose a reviewed subject pack matching the subject and curriculum year.');
        }
        foreach ($template['learning_outcomes'] as $index => $outcome) {
            $code = 'EDL-UNEB-456-S'.$template['senior'].'T'.$template['terms'][0].'-'.($index + 1);
            if (! Outcome::where(['school_id' => $this->schoolId, 'profile_id' => $profile->id, 'subject_id' => $subject->id, 'code' => $code])->exists()) {
                app(Workflow::class)->outcome($profile, ['subject_id' => $subject->id, 'senior' => $template['senior'], 'term_number' => $template['terms'][0],
                    'code' => $code, 'topic' => $template['topic'] ?? 'Data collection /Display', 'outcome' => $outcome, 'competency' => $template['competency'],
                    'skills' => [$template['generic_skill']], 'source_url' => $template['source']['url']]);
            }
        }
        $this->statusMessage = count($template['learning_outcomes']).' reviewed outcomes available from '.$template['title'].'. EDL codes are Edlink record identifiers, not official syllabus codes.';
    }

    public function moderateScore(): void
    {
        $score = app(Workflow::class)->moderate($this->assessment(), (int) $this->studentId, $this->scores, $this->moderationReason, $this->markRevision, $this->outcomeScores, $this->selectedQuestions);
        $this->markRevision = $score->revision;
        $this->statusMessage = 'Moderation saved with previous marks, reason and reviewer in the revision history.';
    }

    private function reportBinding(): Binding
    {
        $this->actor();

        return Binding::where(['school_id' => $this->schoolId, 'student_id' => $this->studentId, 'term_id' => $this->termId])->firstOrFail();
    }

    public function calculateAnnual(): void
    {
        $run = app(ReportingWorkflow::class)->annual($this->reportBinding(), (int) $this->annualSubjectId,
            $this->formativeAssessmentIds, ['method' => $this->caMethod, 'reference' => $this->caReference, 'version' => $this->caVersion, 'rounding' => $this->caRounding], (int) $this->summativeAssessmentId);
        $this->statusMessage = 'Annual calculation '.$run->id.': '.$run->calculation['achievement']['grade'].'. Source trace retained.';
    }

    public function calculateAdvanced(): void
    {
        $run = app(ReportingWorkflow::class)->advanced($this->reportBinding(), (int) $this->annualSubjectId, $this->advancedAssessmentIds);
        $this->statusMessage = 'Aligned A-Level calculation '.$run->id.': '.$run->calculation['achievement']['grade'].'. Construct trace retained.';
    }

    public function draftReport(): void
    {
        app(ReportingWorkflow::class)->draft($this->reportBinding(), $this->reportRemarks + ['annual_run_ids' => array_map('intval', $this->reportRunIds)]);
        $this->statusMessage = 'Report snapshot saved for independent publication.';
    }

    public function publishReport(int $id): void
    {
        $this->actor();
        app(ReportingWorkflow::class)->publish(ReportReview::where('school_id', $this->schoolId)->findOrFail($id));
        $this->statusMessage = 'Reviewed learner report published.';
    }

    public function reviewAssessment(string $action): void
    {
        app(Workflow::class)->transition($this->assessment(), $action, $this->reviewNote);
        $this->statusMessage = 'Assessment workflow updated.';
    }

    public function uploadEvidence(): void
    {
        $a = $this->assessment();
        $this->validate(['upload' => 'required|file|max:10240']);
        app(Workflow::class)->evidence($a, (int) $this->studentId, $this->upload, $this->evidenceMethod, $this->reflection);
        $this->upload = null;
        $this->reflection = '';
        $this->statusMessage = 'Portfolio evidence stored privately.';
    }

    public function createProject(): void
    {
        $this->validate(['projectMembers' => 'required|array|min:1', 'projectMembers.*' => 'required|integer|distinct']);
        $members = array_map('intval', $this->projectMembers);
        app(Workflow::class)->project($this->profile(), $this->projectForm + ['student_ids' => $members, 'milestones' => $this->milestones]);
        $this->statusMessage = 'Integrated project created. Assess its four phases across the S3–S4 cohort.';
    }

    public function recordOfficial(): void
    {
        $form = $this->officialForm;
        $form['subject_id'] = $form['subject_id'] === '' ? null : (int) $form['subject_id'];
        app(Workflow::class)->official($this->profile(), $form);
        $this->statusMessage = 'UNEB result recorded; a different officer must verify it before it appears on reports.';
    }

    public function verifyOfficial(int $id): void
    {
        $this->actor();
        app(Workflow::class)->verifyOfficial(OfficialResult::where('school_id', $this->schoolId)->findOrFail($id));
        $this->statusMessage = 'Official result reference verified.';
    }

    public function render()
    {
        $user = $this->actor();
        $portal = in_array($user->role, ['student', 'parent'], true);
        $manage = Access::allows($user, 'manage');
        $assess = Access::allows($user, 'assess');
        $approve = Access::allows($user, 'approve');
        $publish = Access::allows($user, 'publish');
        $officialAccess = Access::allows($user, 'official');
        $profiles = Profile::where('school_id', $this->schoolId)->orderByDesc('academic_year')->get();
        $subjects = Subject::where('school_id', $this->schoolId)->orderBy('name')->get();
        $classes = SchoolClass::where('school_id', $this->schoolId)->whereIn('education_stage', ['lower_secondary', 'advanced_level'])->orderBy('sort_order')->get();
        if (! $manage && TeacherAcademicScope::isTeacher($user)) {
            $classes = $classes->whereIn('id', TeacherAcademicScope::academicClassIds($user, (int) $this->termId));
        }
        $terms = Term::where('school_id', $this->schoolId)->orderByDesc('year')->orderByDesc('id')->get();
        $students = Student::where('school_id', $this->schoolId);
        if ($portal) {
            $students->whereIn('id', $user->portalStudents()->where('students.school_id', $this->schoolId)->pluck('students.id'));
        } elseif (TeacherAcademicScope::isTeacher($user) && ! $manage) {
            TeacherAcademicScope::scopeStudents($students, $user, (int) $this->termId);
        }
        $students = $students->orderBy('name')->get(['id', 'school_id', 'name', 'admission_no', 'school_class_id']);
        $query = Assessment::where('school_id', $this->schoolId);
        if ($this->profileId) {
            $query->where('profile_id', $this->profileId);
        }
        if ($portal) {
            $query->whereIn('status', $user->role === 'student' ? ['draft', 'published'] : ['published'])->where(function ($q) use ($students) {
                foreach ($students as $s) {
                    $q->orWhereJsonContains('roster', $s->id);
                }if ($students->isEmpty()) {
                    $q->whereRaw('1=0');
                }
            });
        } elseif (! $manage && TeacherAcademicScope::isTeacher($user)) {
            $query->whereIn('school_class_id', $classes->pluck('id'))->where(fn ($q) => $q->whereIn('subject_id', TeacherAcademicScope::subjectAssignments($user, (int) $this->termId)->pluck('subject_id'))->orWhereNull('subject_id'));
        }
        $assessments = $query->with(['subject', 'schoolClass'])->orderByDesc('id')->limit(150)->get();
        $selected = $this->assessmentId ? $assessments->firstWhere('id', (int) $this->assessmentId) : null;
        if ($selected && ! $portal) {
            Access::assessment($selected, 'view');
        }
        $outcomes = Outcome::where('school_id', $this->schoolId)->when($this->profileId, fn ($q) => $q->where('profile_id', $this->profileId))->orderBy('senior')->orderBy('code')->limit(1000)->get();
        $projects = Project::where('school_id', $this->schoolId)->when($this->profileId, fn ($q) => $q->where('profile_id', $this->profileId))->get();
        $officialResults = $officialAccess ? OfficialResult::where('school_id', $this->schoolId)->when($this->profileId, fn ($q) => $q->where('profile_id', $this->profileId))->orderByDesc('id')->limit(100)->get() : collect();
        $report = null;
        if ($this->studentId && $this->termId && $this->tab === 'reports') {
            $student = $students->firstWhere('id', (int) $this->studentId);
            $term = $terms->firstWhere('id', (int) $this->termId);
            if ($student && $term && Binding::where(['school_id' => $this->schoolId, 'student_id' => $student->id, 'term_id' => $term->id])->exists()) {
                $report = app(Reports::class)->learner($student, $term);
            }
        }
        $evidence = $selected ? Evidence::where('school_id', $this->schoolId)->where('assessment_id', $selected->id)->when($portal, fn ($q) => $q->whereIn('student_id', $students->pluck('id')))->get() : collect();
        $bindings = Binding::where('school_id', $this->schoolId)->when($this->profileId, fn ($q) => $q->where('profile_id', $this->profileId))->whereIn('student_id', $students->pluck('id'))->get();

        $transferRecords = collect();
        $checklistRecords = collect();
        $readiness = null;
        if (! $portal && ($manage || ($approve && (! TeacherAcademicScope::isTeacher($user) || TeacherAcademicScope::classIds($user)->contains((int) $students->firstWhere('id', (int) $this->studentId)?->school_class_id)))) && $this->studentId && $this->termId) {
            $binding = Binding::where(['school_id' => $this->schoolId, 'student_id' => $this->studentId, 'term_id' => $this->termId])->first();
            if ($binding) {
                $readiness = app(Readiness::class)->learner($binding);
            }
        }
        if (! $portal && $this->studentId && $this->termId && $students->contains('id', (int) $this->studentId)) {
            $binding = Binding::where(['school_id' => $this->schoolId, 'student_id' => $this->studentId, 'term_id' => $this->termId])->first();
            if ($binding) {
                if ($manage) {
                    $transferRecords = TransferEvidence::where(['school_id' => $this->schoolId, 'binding_id' => $binding->id])->latest('id')->get();
                }
                $checklistRecords = ChecklistRecord::where(['school_id' => $this->schoolId, 'binding_id' => $binding->id])->latest('id')->get();
            }
        }
        $calculationRuns = collect();
        $reportReviews = collect();
        if (! $portal && $approve && $this->studentId && $this->termId) {
            $binding = Binding::where(['school_id' => $this->schoolId, 'student_id' => $this->studentId, 'term_id' => $this->termId])->first();
            if ($binding) {
                $calculationRuns = CalculationRun::where(['school_id' => $this->schoolId, 'binding_id' => $binding->id])->latest('id')->get();
                $reportReviews = ReportReview::where(['school_id' => $this->schoolId, 'binding_id' => $binding->id])->latest('id')->get();
            }
        }
        $independentReview = $selected && $approve && (int) $selected->created_by !== (int) $user->id && ! $selected->scores()->where('recorded_by', $user->id)->exists();
        $selectedOutcomes = $selected ? Outcome::where('school_id', $this->schoolId)->whereIn('id', $selected->outcome_ids)->get() : collect();
        $markRevisions = $selected && $this->studentId && ! $portal ? MarkRevision::where('school_id', $this->schoolId)
            ->whereIn('score_id', $selected->scores()->where('student_id', $this->studentId)->select('id'))->orderByDesc('revision')->get() : collect();
        $constructs = Construct::where('school_id', $this->schoolId)->where('profile_id', $this->profileId ?: 0)->get();
        $subjectChecklistInventory = collect(json_decode(
            file_get_contents(base_path('docs/curriculum/sources/subject-checklist-index.json')),
            true,
        ) ?: []);
        $checklistCoverage = [
            'total' => $subjectChecklistInventory->count(),
            'verified' => $subjectChecklistInventory->where('loaded_as_verified_content', true)->count(),
            'pending' => $subjectChecklistInventory->where('review_status', 'pending_subject_review')->count(),
        ];

        return view('livewire.curriculum.workspace', compact('user', 'portal', 'manage', 'assess', 'approve', 'publish', 'officialAccess', 'profiles', 'subjects', 'classes', 'terms', 'students', 'assessments', 'selected', 'outcomes', 'projects', 'officialResults', 'report', 'evidence', 'bindings', 'calculationRuns', 'reportReviews', 'selectedOutcomes', 'markRevisions', 'constructs', 'checklistRecords', 'readiness', 'independentReview', 'transferRecords', 'checklistCoverage'))->title('Secondary curriculum');
    }
}
