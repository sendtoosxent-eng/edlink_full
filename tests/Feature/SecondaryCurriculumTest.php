<?php

use App\Livewire\SecondaryCurriculum;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\MarkRevision;
use App\Models\Curriculum\Outcome;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\Score;
use App\Models\Designation;
use App\Models\Exam;
use App\Models\GradingScale;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentCategory;
use App\Models\StudentEnrolment;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\Curriculum\Access;
use App\Services\Curriculum\AdvancedWorkflow;
use App\Services\Curriculum\Checklists;
use App\Services\Curriculum\Engine;
use App\Services\Curriculum\Readiness;
use App\Services\Curriculum\ReportingWorkflow;
use App\Services\Curriculum\Reports;
use App\Services\Curriculum\TransferWorkflow;
use App\Services\Curriculum\Workflow;
use App\Support\DesignationPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = School::create(['name' => 'Secondary School', 'slug' => 'cbc-school', 'school_type' => 'secondary', 'license_status' => 'active']);
    $this->term = Term::create(['school_id' => $this->school->id, 'name' => 'Term 1', 'term_number' => 1, 'year' => 2026, 'is_current' => true, 'status' => 'open', 'locked' => false]);
    $this->class = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Senior 3', 'education_stage' => 'lower_secondary', 'sort_order' => 3]);
    $this->subject = Subject::create(['school_id' => $this->school->id, 'name' => 'Physics', 'code' => 'PHY']);
    $this->admin = User::factory()->create(['school_id' => $this->school->id, 'role' => 'admin']);
    $this->reviewer = User::factory()->create(['school_id' => $this->school->id, 'role' => 'admin']);
    $this->teacher = User::factory()->create(['school_id' => $this->school->id, 'role' => 'teacher']);
    DB::table('staff_subjects')->insert(['school_id' => $this->school->id, 'term_id' => $this->term->id, 'school_class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'user_id' => $this->teacher->id]);
    $this->student = Student::create(['school_id' => $this->school->id, 'school_class_id' => $this->class->id, 'term_id' => $this->term->id, 'name' => 'Learner A', 'admission_no' => 'CBC-1', 'status' => 'active']);
    $category = StudentCategory::create(['school_id' => $this->school->id, 'name' => 'Day']);
    StudentEnrolment::create(['student_category_id' => $category->id, 'enrolled_at' => '2026-02-01', 'school_id' => $this->school->id, 'school_class_id' => $this->class->id, 'student_id' => $this->student->id, 'term_id' => $this->term->id, 'status' => 'active']);
    $this->actingAs($this->admin);
    $this->workflow = app(Workflow::class);
    $this->profile = $this->workflow->profile(['name' => 'School CBC 2026', 'framework' => 'uce_cbc', 'academic_year' => 2026, 'cohort' => '2024 entry', 'source_url' => 'https://ncdc.go.ug/',
        'policy' => ['internal_weights' => ['aoi' => 100], 'bands' => [['minimum' => 0, 'maximum' => 50, 'grade' => 'Developing', 'descriptor' => 'School developing descriptor'], ['minimum' => 50, 'maximum' => 100, 'grade' => 'Competent', 'descriptor' => 'School competent descriptor']]]]);
    $this->workflow->bind($this->profile, $this->term->id, $this->class->id);
    $this->outcome = $this->workflow->outcome($this->profile, ['subject_id' => $this->subject->id, 'senior' => 3, 'term_number' => 1, 'code' => 'P-1', 'topic' => 'School-authored test topic', 'outcome' => 'Apply an observed principle to a practical problem.', 'competency' => 'Explain and justify a solution.', 'source_url' => 'https://ncdc.go.ug/']);
    $this->input = ['term_id' => $this->term->id, 'school_class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'title' => 'Scenario assessment', 'kind' => 'aoi', 'outcome_ids' => [$this->outcome->id],
        'rubric' => [['key' => 'apply', 'label' => 'Application', 'maximum' => 4, 'descriptor' => 'School-approved criterion for this test fixture.']],
        'questions' => [['scenario' => 'A community needs an evidence-based solution.', 'prompt' => 'Explain and justify your proposed solution.', 'outcome_ids' => [$this->outcome->id], 'criterion_keys' => ['apply']]]];
});

it('creates a working curriculum screen and preserves school-specific configuration', function () {
    $this->get(route('curriculum.index'))->assertOk()->assertSee('Secondary curriculum')->assertSee('School CBC 2026');
    Livewire::actingAs($this->admin)->test(SecondaryCurriculum::class)->set('tab', 'outcomes')->set('profileId', (string) $this->profile->id)->assertSee('P-1');
    expect(Binding::count())->toBe(1)->and(GradingScale::where('school_id', $this->school->id)->count())->toBe(0);
});

it('restricts the new curriculum to schools whose type is secondary', function () {
    foreach (['primary', 'combined', 'tertiary', 'kindergarten'] as $type) {
        $school = School::create(['name' => ucfirst($type).' School', 'slug' => $type.'-curriculum-school', 'school_type' => $type, 'license_status' => 'active']);
        $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);

        expect(Access::allows($admin, 'view'))->toBeFalse();
        $this->actingAs($admin)->get(route('curriculum.index'))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('Secondary curriculum');
        $this->get(route('exams.setup', ['curriculum' => 1]))
            ->assertOk()->assertSee('Traditional examination grading')->assertDontSee('Competency-based secondary curriculum');
        $this->get(route('grading-scales.index', ['curriculum' => 1]))
            ->assertOk()->assertSee('Traditional examination grading')->assertDontSee('Competency-based secondary curriculum');
    }
});

it('marks reviews publishes and produces a private learner PDF with frozen evidence', function () {
    Storage::fake('local');
    $this->actingAs($this->teacher);
    $a = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($a, $this->student->id, ['apply' => 3], 'Apply the reasoning to another context next.');
    $e = $this->workflow->evidence($a, $this->student->id, UploadedFile::fake()->create('portfolio.pdf', 10, 'application/pdf'), 'product', 'Evidence reflection');
    $this->workflow->transition($a, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($a, 'approve');
    $this->workflow->transition($a, 'publish');
    $score = Score::firstOrFail();
    expect((float) $score->percentage)->toEqual(75.0)->and($score->snapshot['grade']['grade'])->toBe('Competent');
    $report = app(Reports::class)->learner($this->student, $this->term);
    expect($report['rows'][0]['internal']['percentage'])->toEqual(75.0);
    $this->get(route('curriculum.report', [$this->student, $this->term]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('curriculum.paper', $a))->assertOk();
    $this->get(route('curriculum.rubric', $a))->assertOk();
    $this->get(route('curriculum.evidence', $e))->assertDownload('portfolio.pdf');
    expect(fn () => $this->workflow->mark($a, $this->student->id, ['apply' => 4], 'Changed'))->toThrow(ValidationException::class);
});

it('rejects incomplete rubrics and self approval and keeps drafts away from parents', function () {
    $a = $this->workflow->assessment($this->profile, $this->input);
    expect(fn () => $this->workflow->mark($a, $this->student->id, [], 'Feedback'))->toThrow(ValidationException::class);
    expect(fn () => $this->workflow->mark($a, $this->student->id, ['apply' => 5], 'Feedback'))->toThrow(ValidationException::class);
    expect(fn () => $this->workflow->transition($a, 'submit'))->toThrow(ValidationException::class);
    $this->workflow->mark($a, $this->student->id, ['apply' => 0], 'No evidence yet; begin with the first practical task.');
    $this->workflow->transition($a, 'submit');
    expect(fn () => $this->workflow->transition($a, 'approve'))->toThrow(ValidationException::class);
    $parent = User::factory()->create(['school_id' => $this->school->id, 'role' => 'parent']);
    $parent->portalStudents()->attach($this->student->id, ['school_id' => $this->school->id]);
    $this->actingAs($parent);
    $report = app(Reports::class)->learner($this->student, $this->term);
    expect($report['rows'])->toBe([]);
    $this->get(route('curriculum.paper', $a))->assertForbidden();
});

it('keeps unverified UNEB results separate from school calculations', function () {
    $result = $this->workflow->official($this->profile, ['student_id' => $this->student->id, 'subject_id' => $this->subject->id, 'component' => 'subject', 'exam_year' => 2026, 'candidate_number' => 'TEST/001', 'grade' => 'B', 'reference' => 'School-verified official result sheet reference']);
    expect(app(Reports::class)->learner($this->student, $this->term)['official'])->toHaveCount(0);
    expect(fn () => $this->workflow->verifyOfficial($result))->toThrow(ValidationException::class);
    $this->actingAs($this->reviewer);
    $this->workflow->verifyOfficial($result);
    expect(app(Reports::class)->learner($this->student, $this->term)['official'])->toHaveCount(1);
    expect(Engine::uceForecast(75, 60))->toBe(63.0)->and(Engine::uceForecast(null, 60))->toBeNull();
    expect(Engine::grade(90, [])['grade'])->toBe('Not configured');
});

it('refuses cross school access and prevents generic legacy exams for CBC bound classes', function () {
    $foreign = School::create(['name' => 'Other', 'slug' => 'other-cbc', 'license_status' => 'active']);
    $other = User::factory()->create(['school_id' => $foreign->id, 'role' => 'admin']);
    $a = $this->workflow->assessment($this->profile, $this->input);
    $this->actingAs($other);
    $this->get(route('curriculum.paper', $a))->assertNotFound();
    $this->get(route('curriculum.report', [$this->student, $this->term]))->assertNotFound();
    $this->actingAs($this->admin);
    expect(fn () => Exam::create(['school_id' => $this->school->id, 'term_id' => $this->term->id, 'school_class_id' => $this->class->id, 'name' => 'Wrong engine']))->toThrow(ValidationException::class);
    $new = $this->workflow->profile(['name' => 'Another version', 'framework' => 'uce_cbc', 'academic_year' => 2026, 'cohort' => '2024 entry', 'source_url' => 'https://ncdc.go.ug/', 'policy' => []]);
    expect(fn () => $this->workflow->bind($new, $this->term->id, $this->class->id))->toThrow(ValidationException::class);
});

it('validates policy bands without inventing official thresholds', function () {
    expect(fn () => Engine::policy(['bands' => [['minimum' => 0, 'maximum' => 100, 'grade' => 'D1', 'descriptor' => 'Invalid legacy band']]], 'uce_cbc'))->toThrow(ValidationException::class);
    expect(fn () => Engine::policy(['internal_weights' => ['aoi' => 20]], 'uce_cbc'))->toThrow(ValidationException::class);
    expect(Engine::internal(['aoi' => [50, 100]], ['internal_weights' => ['aoi' => 100]])['percentage'])->toEqual(75.0);
    expect(Engine::internal([], ['internal_weights' => ['aoi' => 100]])['percentage'])->toBeNull();
});

it('keeps integrated project phases separate and follows an S3 S4 cohort', function () {
    $project = $this->workflow->project($this->profile, ['title' => 'Community project', 'theme' => 'School test theme linked to guidance', 'source_url' => 'https://ereg.uneb.ac.ug/index',
        'start_year' => '2026', 'end_year' => '2027', 'student_ids' => [$this->student->id],
        'milestones' => collect(['planning', 'implementation', 'reporting', 'dissemination'])->mapWithKeys(fn ($phase) => [$phase => ['due' => '2027-05-01', 'description' => 'School-entered checklist reference']])->all()]);
    $input = $this->input;
    $input['kind'] = 'integrated_project';
    $input['subject_id'] = null;
    $input['project_id'] = $project->id;
    $input['project_phase'] = 'planning';
    $a = $this->workflow->assessment($this->profile, $input);
    $this->workflow->mark($a, $this->student->id, ['apply' => 2], 'Refine the project plan with evidence.');
    $this->workflow->transition($a, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($a, 'approve');
    $this->workflow->transition($a, 'publish');
    $report = app(Reports::class)->learner($this->student, $this->term);
    expect($report['rows'])->toBe([])->and($report['projectReports'][0]['phases'])->toHaveCount(1)
        ->and($report['projectReports'][0]['missing'])->toBe(['implementation', 'reporting', 'dissemination']);
});

it('prevents timetable clashes and locks closed-term assessment records', function () {
    $input = $this->input + ['starts_at' => '2026-03-02 09:00:00', 'ends_at' => '2026-03-02 10:00:00', 'venue' => 'Room 1'];
    $a = $this->workflow->assessment($this->profile, $input);
    expect(fn () => $this->workflow->assessment($this->profile, $input))->toThrow(ValidationException::class);
    $this->term->update(['locked' => true]);
    expect(fn () => $this->workflow->mark($a, $this->student->id, ['apply' => 1], 'Feedback'))->toThrow(ValidationException::class);
});

it('creates school curriculum grading from ordinary form fields', function () {
    Livewire::actingAs($this->admin)->test(SecondaryCurriculum::class)
        ->set('profileForm.name', 'Form configured curriculum')
        ->set('profileForm.academic_year', 2026)
        ->set('profileForm.cohort', 'S1 entry 2026')
        ->call('addGradeBand')
        ->set('gradeBands.0', ['minimum' => 0, 'maximum' => 100, 'grade' => 'School', 'descriptor' => 'School assessment descriptor'])
        ->set('componentWeights', ['aoi' => 40, 'internal_exam' => 60, 'ca' => ''])
        ->call('createProfile')
        ->assertHasNoErrors();

    $profile = Profile::where('name', 'Form configured curriculum')->firstOrFail();
    expect($profile->policy['internal_weights'])->toBe(['aoi' => 40, 'internal_exam' => 60])
        ->and($profile->policy['bands'][0]['grade'])->toBe('School');
});

it('retains partial marks and independent moderation revisions without rewriting published results', function () {
    $this->actingAs($this->teacher);
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $score = $this->workflow->mark($assessment, $this->student->id, ['apply' => 2.5], 'Explain the conclusion.', [$this->outcome->id => 2.5], 'Communicates clearly.', 'Works responsibly.');
    $this->workflow->transition($assessment, 'submit');
    expect(fn () => $this->workflow->moderate($assessment, $this->student->id, ['apply' => 3], 'Checked against the rubric.', 1))->toThrow(HttpException::class);
    $this->actingAs($this->reviewer);
    $score = $this->workflow->moderate($assessment, $this->student->id, ['apply' => 3.25], 'Evidence supports additional partial credit.', 1);
    expect((float) $score->total)->toBe(3.25)->and($score->revision)->toBe(2);
    expect(fn () => $this->workflow->moderate($assessment, $this->student->id, ['apply' => 3], 'Stale moderation request.', 1))->toThrow(ValidationException::class);
    $this->workflow->transition($assessment, 'approve');
    $this->workflow->transition($assessment, 'publish');
    $frozen = $score->fresh()->snapshot;
    expect($frozen['question_scores'][0]['score'])->toBe(3.25)
        ->and($frozen['outcome_scores'][(string) $this->outcome->id])->toBe(2.5)
        ->and(MarkRevision::where('score_id', $score->id)->count())->toBe(2);
    expect(fn () => $this->workflow->moderate($assessment, $this->student->id, ['apply' => 1], 'Attempted published change.', 2))->toThrow(ValidationException::class);
    expect($score->fresh()->snapshot)->toBe($frozen);
});

it('freezes curriculum policy identities and keeps school annual grades separate from official UCE records', function () {
    expect($this->profile->policy['contexts']['lower_secondary_end_of_year']['key'])->toBe('ncdc_annual_2022_v1')
        ->and($this->profile->policy['contexts']['official_uce_record']['percentage_thresholds'])->toBeNull();
    expect(fn () => $this->profile->update(['policy' => []]))->toThrow(ValidationException::class);
});

it('rejects duplicated question criteria so marks cannot be counted twice', function () {
    $input = $this->input;
    $input['questions'][] = $input['questions'][0];
    expect(fn () => $this->workflow->assessment($this->profile, $input))->toThrow(ValidationException::class);
});

it('requires the correct cohort and distinguishes not assessed from observed checklist indicators', function () {
    $math = Subject::create(['school_id' => $this->school->id, 'name' => 'Mathematics', 'code' => 'MATH']);
    $binding = Binding::firstOrFail();
    $template = Checklists::templates()['uneb_math_s3_t1_2026_v1'];
    $observations = array_fill_keys(array_column($template['indicators'], 'key'), false);
    $observations['L1_SC_1'] = true;
    $observations['L1_GS_1'] = null;
    $service = app(Checklists::class);
    $record = $service->record($binding, $math->id, 'uneb_math_s3_t1_2026_v1', $observations, 'Portfolio 2026-001');
    expect($record->counts['Level 1: Imitation / SC']['observed'])->toBe(1)
        ->and($record->counts['Level 1: Imitation / GS']['not_assessed'])->toBe(1);
    expect(fn () => $service->approve($record))->toThrow(ValidationException::class);
    $this->actingAs($this->reviewer);
    $service->approve($record);
    expect($record->fresh()->status)->toBe('approved');
    expect(fn () => $service->record($binding, null, 'uneb_project_implementation_s4_2027_v1', [], 'Wrong cohort'))->toThrow(ValidationException::class);
});

it('does not treat a transfer record as verified UNEB receipt without a reference and independent verification', function () {
    $binding = Binding::firstOrFail();
    $service = app(TransferWorkflow::class);
    $record = $service->record($binding, ['origin_school' => 'Prior Secondary', 'academic_year' => 2025, 'school_record_reference' => 'Prior school signed report']);
    expect(fn () => $service->verify($record))->toThrow(ValidationException::class);
    $this->actingAs($this->reviewer);
    $service->verify($record);
    expect($record->fresh()->verified_at)->not->toBeNull()->and($record->fresh()->uneb_submission_reference)->toBeNull();
});

it('isolates curriculum evidence and report reviews between schools', function () {
    $binding = Binding::firstOrFail();
    $other = School::create(['name' => 'Other Secondary', 'slug' => 'other-secondary', 'school_type' => 'secondary', 'license_status' => 'active']);
    $outsider = User::factory()->create(['school_id' => $other->id, 'role' => 'admin']);
    $this->actingAs($outsider);
    $this->get(route('curriculum.report', [$this->student, $this->term]))->assertNotFound();
    try {
        app(TransferWorkflow::class)->record($binding, ['origin_school' => 'Forged', 'academic_year' => 2025, 'school_record_reference' => 'Forged record']);
        $this->fail('Another school was able to write transfer evidence.');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(404);
    }
});

it('preserves current-term curriculum bindings and allows a different future-term policy without changing historical evidence', function () {
    $other = $this->workflow->profile(['name' => 'Next curriculum', 'framework' => 'uce_cbc', 'academic_year' => 2026, 'cohort' => '2024 entry', 'source_url' => 'https://ncdc.go.ug/', 'policy' => []]);
    expect(fn () => $this->workflow->bind($other, $this->term->id, $this->class->id))->toThrow(ValidationException::class);
    $next = Term::create(['school_id' => $this->school->id, 'name' => 'Term 2', 'term_number' => 2, 'year' => 2026, 'is_current' => false, 'status' => 'open', 'locked' => false]);
    $count = $this->workflow->bind($other, $next->id, $this->class->id);
    expect($count)->toBe(1)->and(Binding::where('term_id', $this->term->id)->value('profile_id'))->toBe($this->profile->id);
});

it('uses independent report publication and freezes leadership and term evidence', function () {
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($assessment, $this->student->id, ['apply' => 3], 'Show the practical steps.', [$this->outcome->id => 2.5], 'Explains findings.', 'Respects others.');
    $this->workflow->transition($assessment, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($assessment, 'approve');
    $this->workflow->transition($assessment, 'publish');
    $service = app(ReportingWorkflow::class);
    $review = $service->draft(Binding::firstOrFail(), ['class_teacher' => 'Continues to improve.', 'head_teacher' => 'Keep practising.', 'games_clubs' => 'Science club.', 'annual_run_ids' => []]);
    expect(fn () => $service->publish($review))->toThrow(ValidationException::class);
    $this->actingAs($this->admin);
    $service->publish($review);
    $report = app(Reports::class)->learner($this->student, $this->term);
    expect($report['ranking'])->toBeFalse()->and($report['reportReview']->id)->toBe($review->id)
        ->and($report['rows'][0]['attempts'][0]['competencies'][0]['calculation']['score'])->toBe(2.5)
        ->and($report['rows'][0]['attempts'][0]['generic_skills'])->toBe('Explains findings.');
    $this->get(route('curriculum.report', [$this->student, $this->term]))->assertOk();
});

it('calculates annual reports from published AOI and annual examination evidence with a retained source manifest', function () {
    $reportTerm = Term::create(['school_id' => $this->school->id, 'name' => 'Term 3', 'term_number' => 3, 'year' => 2026, 'is_current' => false, 'status' => 'open', 'locked' => false]);
    $this->workflow->bind($this->profile, $reportTerm->id, $this->class->id);
    $reportBinding = Binding::where('term_id', $reportTerm->id)->firstOrFail();
    $aoi = $this->workflow->assessment($this->profile, $this->input);
    $annual = $this->workflow->assessment($this->profile, array_replace($this->input, ['title' => 'Annual examination', 'kind' => 'annual_exam', 'term_id' => $reportTerm->id]));
    foreach ([$aoi, $annual] as $a) {
        $this->workflow->mark($a, $this->student->id, ['apply' => 3], 'Shows sound practical application.', [$this->outcome->id => 2.5]);
        $this->workflow->transition($a, 'submit');
    }
    $this->actingAs($this->reviewer);
    foreach ([$aoi, $annual] as $a) {
        $this->workflow->transition($a, 'approve');
        $this->workflow->transition($a, 'publish');
    }
    $service = app(ReportingWorkflow::class);
    $run = $service->annual($reportBinding, $this->subject->id, [$aoi->id], ['method' => 'mean_percentage', 'reference' => 'School assessment committee 2026', 'version' => '1', 'rounding' => 'none'], $annual->id);
    expect($run->calculation['formative'])->toEqual(15.0)->and($run->calculation['summative'])->toEqual(60.0)
        ->and($run->calculation['score'])->toEqual(75.0)->and($run->calculation['achievement']['grade'])->toBe('B')
        ->and($run->calculation['formative_trace']['required_ids'])->toBe([$aoi->id]);
    $review = $service->draft($reportBinding, ['class_teacher' => 'A steady year of improvement.', 'head_teacher' => 'Continue with practical work.', 'annual_run_ids' => [$run->id]]);
    $this->actingAs($this->admin);
    $service->publish($review);
    expect(app(Reports::class)->learner($this->student, $reportTerm)['annual'][0]['calculation']['score'])->toEqual(75.0);
});

it('embeds the curriculum engine in the existing examination and grading modules', function () {
    $this->get(route('exams.setup', ['curriculum' => 1]))->assertOk()->assertSee('Design an assessment and question paper');
    $this->get(route('grading-scales.index', ['curriculum' => 1]))->assertOk()->assertSee('Separate assessment and reporting policies')->assertSee('A*');
});

it('combines A-Level raw evidence per construct before assigning subject weights independently from O-Level grades', function () {
    $term = Term::create(['school_id' => $this->school->id, 'name' => 'Advanced Term 2', 'term_number' => 2, 'year' => 2026, 'is_current' => false, 'status' => 'open', 'locked' => false]);
    $class = SchoolClass::create(['school_id' => $this->school->id, 'name' => 'Senior 5', 'education_stage' => 'advanced_level', 'sort_order' => 5]);
    $student = Student::create(['school_id' => $this->school->id, 'school_class_id' => $class->id, 'term_id' => $term->id, 'name' => 'Advanced Learner', 'admission_no' => 'ADV-1', 'status' => 'active']);
    $profile = $this->workflow->profile(['name' => 'Aligned test curriculum', 'framework' => 'uace_aligned', 'academic_year' => 2026, 'cohort' => '2025 advanced entry', 'source_url' => 'https://ncdc.go.ug/', 'policy' => []]);
    $this->workflow->bind($profile, $term->id, $class->id);
    $outcome = $this->workflow->outcome($profile, ['subject_id' => $this->subject->id, 'senior' => 5, 'term_number' => 2, 'code' => 'TEST-ADV-1', 'topic' => 'Synthetic fixture', 'outcome' => 'Synthetic outcome for aggregate calculation testing.', 'competency' => 'Synthetic competency fixture.', 'source_url' => 'https://ncdc.go.ug/']);
    $bands = [];
    foreach ([[0, 0, 1], [0.0001, 2, 2], [2.0001, 4, 3], [4.0001, 6, 4], [6.0001, 8, 5]] as [$min,$max,$weight]) {
        $bands[] = ['minimum' => $min, 'maximum' => $max, 'weight' => $weight, 'descriptor' => 'Synthetic test construct weight '.$weight];
    }
    $construct = app(AdvancedWorkflow::class)->construct($profile, ['subject_id' => $this->subject->id, 'code' => 'TEST-AO1', 'title' => 'Synthetic construct', 'paper_number' => 1, 'bands' => $bands, 'source_url' => 'https://ncdc.go.ug/']);
    $papers = [];
    foreach ([1, 2] as $number) {
        $a = $this->workflow->assessment($profile, ['term_id' => $term->id, 'school_class_id' => $class->id, 'subject_id' => $this->subject->id, 'title' => 'Test paper '.$number, 'kind' => 'aoi', 'outcome_ids' => [$outcome->id],
            'rubric' => [['key' => 'criterion', 'label' => 'Synthetic criterion', 'maximum' => 4, 'descriptor' => 'Test fixture only.', 'construct_id' => $construct->id]],
            'questions' => [['scenario' => 'Synthetic scenario.', 'prompt' => 'Explain the test solution.', 'outcome_ids' => [$outcome->id], 'criterion_keys' => ['criterion']]]]);
        $this->workflow->mark($a, $student->id, ['criterion' => 3], 'Test evidence supports the conclusion.');
        $this->workflow->transition($a, 'submit');
        $papers[] = $a;
    }
    $this->actingAs($this->reviewer);
    foreach ($papers as $a) {
        $this->workflow->transition($a, 'approve');
        $this->workflow->transition($a, 'publish');
    }
    $binding = Binding::where('student_id', $student->id)->where('term_id', $term->id)->firstOrFail();
    $run = app(ReportingWorkflow::class)->advanced($binding, $this->subject->id, array_map(fn ($a) => $a->id, $papers));
    expect($run->calculation['achievement']['grade'])->toBe('B')->and($run->calculation['constructs'][0]['raw_score'])->toEqual(6)
        ->and($run->calculation['constructs'][0]['achievement_weight'])->toBe(4)
        ->and($run->calculation['policy']['context'])->toBe('aligned_advanced_secondary');
    $partial = app(ReportingWorkflow::class)->advanced($binding, $this->subject->id, [$papers[0]->id]);
    expect($partial->calculation['achievement']['status'])->toBe('review_required');
    expect(fn () => app(ReportingWorkflow::class)->annual($binding, $this->subject->id, [$papers[0]->id], [], $papers[1]->id))->toThrow(ValidationException::class);
});

it('preserves previously published report versions when later assessment evidence is published', function () {
    $service = app(ReportingWorkflow::class);
    $binding = Binding::firstOrFail();
    $first = $service->draft($binding, ['class_teacher' => 'Initial review.', 'head_teacher' => 'Initial leadership review.', 'annual_run_ids' => []]);
    $this->actingAs($this->reviewer);
    $service->publish($first);
    $this->actingAs($this->admin);
    $a = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($a, $this->student->id, ['apply' => 3], 'New evidence after the first report.');
    $this->workflow->transition($a, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($a, 'approve');
    $this->workflow->transition($a, 'publish');
    $second = $service->draft($binding, ['class_teacher' => 'Updated review.', 'head_teacher' => 'Updated leadership review.', 'annual_run_ids' => []]);
    $this->actingAs($this->admin);
    $service->publish($second);
    expect(app(Reports::class)->learner($this->student, $this->term, $first->id)['rows'])->toBe([])
        ->and(app(Reports::class)->learner($this->student, $this->term, $second->id)['rows'])->toHaveCount(1);
    expect(fn () => $first->update(['content' => []]))->toThrow(ValidationException::class);
    $this->get(route('curriculum.report', [$this->student, $this->term, 'review' => $first->id]))->assertOk();
});

it('opens a learner report from the workspace selector without losing the school scope', function () {
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($assessment, $this->student->id, ['apply' => 3], 'Workspace report feedback.', [$this->outcome->id => 2.5]);
    $this->workflow->transition($assessment, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($assessment, 'approve');
    $this->workflow->transition($assessment, 'publish');
    Livewire::actingAs($this->reviewer)->test(SecondaryCurriculum::class)
        ->set('tab', 'reports')->set('studentId', (string) $this->student->id)->assertOk()->assertSee('Workspace report feedback.')->assertSee('Outstanding');
});

it('does not let an older complete checklist hide newly approved unassessed evidence', function () {
    $math = Subject::create(['school_id' => $this->school->id, 'name' => 'Mathematics', 'code' => 'MATH-CHECK']);
    DB::table('class_subjects')->insert(['school_id' => $this->school->id, 'term_id' => $this->term->id, 'school_class_id' => $this->class->id, 'subject_id' => $math->id]);
    $binding = Binding::firstOrFail();
    $template = Checklists::templates()['uneb_math_s3_t1_2026_v1'];
    $observations = array_fill_keys(array_column($template['indicators'], 'key'), false);
    $service = app(Checklists::class);
    $first = $service->record($binding, $math->id, 'uneb_math_s3_t1_2026_v1', $observations, 'Complete observation record');
    $this->actingAs($this->reviewer);
    $service->approve($first);
    $this->actingAs($this->admin);
    $observations['L1_SC_1'] = null;
    $second = $service->record($binding, $math->id, 'uneb_math_s3_t1_2026_v1', $observations, 'Revised evidence awaiting assessment');
    $this->actingAs($this->reviewer);
    $service->approve($second);
    $readiness = app(Readiness::class)->learner($binding);
    expect(collect($readiness['issues'])->contains(fn ($issue) => str_contains($issue, 'Mathematics: approved subject observation achievement')))->toBeTrue();
});

it('loads each reviewed mathematics term pack without duplicate outcomes or invented checklist percentages', function () {
    $this->subject->update(['name' => 'Mathematics']);
    foreach (['s3_t1' => [3, 1, 4, 50], 's3_t2' => [3, 2, 1, 55], 's3_t3' => [3, 3, 3, 45], 's4_t1' => [4, 1, 2, 60], 's4_t2' => [4, 2, 3, 55]] as $suffix => [$senior, $term, $outcomes, $indicators]) {
        $key = 'uneb_math_'.$suffix.'_2026_v1';
        $pack = Checklists::templates()[$key];
        expect($pack['percentage_conversion'])->toBeNull()->and($pack['indicators'])->toHaveCount($indicators);
        expect(hash_file('sha256', base_path($pack['source']['path'])))->toBe($pack['source']['sha256']);
        Livewire::actingAs($this->admin)->test(SecondaryCurriculum::class)
            ->set('profileId', (string) $this->profile->id)->set('outcomeForm.subject_id', (string) $this->subject->id)
            ->set('reviewedPackKey', $key)->call('loadReviewedOutcomes')->assertHasNoErrors()
            ->call('loadReviewedOutcomes')->assertHasNoErrors();
        expect(Outcome::where('profile_id', $this->profile->id)
            ->where('code', 'like', 'EDL-UNEB-456-S'.$senior.'T'.$term.'-%')->count())->toBe($outcomes);
        $counts = Checklists::count($pack, array_fill_keys(array_column($pack['indicators'], 'key'), true));
        expect(collect($counts)->sum('observed'))->toBe($indicators)->and(collect($counts)->sum('not_assessed'))->toBe(0);
    }
});

it('rejects non finite outcome achievement at the marking boundary', function () {
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    foreach ([NAN, INF, -INF] as $value) {
        expect(fn () => $this->workflow->mark($assessment, $this->student->id, ['apply' => 2], 'Useful feedback', [$this->outcome->id => $value]))
            ->toThrow(ValidationException::class);
    }
    expect(Score::count())->toBe(0);
});

it('exports only rostered learners and neutralizes spreadsheet formulas without per learner queries', function () {
    $this->student->update(['name' => '=HYPERLINK("https://example.invalid")']);
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($assessment, $this->student->id, ['apply' => 2], '@unsafe spreadsheet text');
    $this->workflow->transition($assessment, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($assessment, 'approve');
    DB::enableQueryLog();
    $response = $this->get(route('curriculum.export', $assessment))->assertOk();
    $csv = $response->streamedContent();
    $studentQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "students"'));
    DB::disableQueryLog();
    expect($studentQueries)->toHaveCount(1);
    $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), array_filter(explode("\n", trim($csv))));
    expect($rows[1][3])->toStartWith("'=")->and($rows[1][8])->toBe("'@unsafe spreadsheet text");
});

it('serves published curriculum reports with the expected school role permissions', function (string $key) {
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($assessment, $this->student->id, ['apply' => 3], 'Published role acceptance feedback', [$this->outcome->id => 2.5]);
    $this->workflow->transition($assessment, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($assessment, 'approve');
    $this->workflow->transition($assessment, 'publish');
    if ($key === 'administrator') {
        $actor = $this->admin;
    } elseif (in_array($key, ['student', 'parent'], true)) {
        $actor = User::factory()->create(['school_id' => $this->school->id, 'role' => $key]);
        $actor->portalStudents()->attach($this->student->id, ['school_id' => $this->school->id]);
    } else {
        $definition = DesignationPermissions::definitions()[$key];
        $designation = Designation::create(['school_id' => $this->school->id, 'default_key' => $key,
            'name' => $definition['name'], 'permissions' => $definition['permissions']]);
        $actor = User::factory()->create(['school_id' => $this->school->id, 'role' => $definition['role'], 'designation_id' => $designation->id]);
        if ($key === 'class_teacher') {
            $this->class->update(['class_teacher_user_id' => $actor->id]);
        } elseif ($key === 'subject_teacher') {
            DB::table('staff_subjects')->insert(['school_id' => $this->school->id, 'term_id' => $this->term->id,
                'school_class_id' => $this->class->id, 'subject_id' => $this->subject->id, 'user_id' => $actor->id]);
        }
    }
    $this->actingAs($actor);
    $this->get(route('curriculum.index'))->assertOk();
    $report = app(Reports::class)->learner($this->student, $this->term);
    expect($report['rows'][0]['attempts'][0]['feedback'])->toBe('Published role acceptance feedback');
    $canApprove = in_array($key, ['administrator', 'head_teacher', 'head_of_department'], true);
    expect(Access::allows($actor, 'approve'))->toBe($canApprove);
    if (in_array($key, ['parent', 'student'], true)) {
        $this->get(route('curriculum.export', $assessment))->assertForbidden();
        $this->get(route('curriculum.paper', $assessment))->assertForbidden();
    }
})->with(['administrator', 'head_teacher', 'head_of_department', 'subject_teacher', 'class_teacher', 'student', 'parent']);

it('preserves published marks against direct model edits and deletion', function () {
    $assessment = $this->workflow->assessment($this->profile, $this->input);
    $this->workflow->mark($assessment, $this->student->id, ['apply' => 3], 'Retained published feedback');
    $this->workflow->transition($assessment, 'submit');
    $this->actingAs($this->reviewer);
    $this->workflow->transition($assessment, 'approve');
    $this->workflow->transition($assessment, 'publish');
    $score = Score::sole();
    expect(fn () => $score->update(['feedback' => 'Rewritten history']))->toThrow(ValidationException::class);
    expect(fn () => $score->fresh()->delete())->toThrow(ValidationException::class);
    expect($score->fresh()->feedback)->toBe('Retained published feedback');
});
