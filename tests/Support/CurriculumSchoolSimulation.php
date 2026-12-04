<?php

/** Fictional records only. Run after CurriculumBrowserFixture.php in its dedicated database. */
use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Profile;
use App\Models\Designation;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentCategory;
use App\Models\StudentEnrolment;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\Curriculum\AdvancedWorkflow;
use App\Services\Curriculum\Workflow;
use App\Support\DesignationPermissions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== '/tmp/edlink-curriculum-browser.sqlite') {
    throw new RuntimeException('Simulation requires the dedicated temporary test database.');
}
$school = School::where('slug', 'curriculum-browser-test')->where('school_number', 'CBC-TEST')->sole();
if (School::count() !== 1 || Assessment::count() || Student::count() !== 6) {
    throw new RuntimeException('Simulation requires the untouched six-learner fictional fixture; refuses to overwrite records.');
}
$started = microtime(true);
DB::transaction(function () use ($school) {
    $term = Term::where('school_id', $school->id)->sole();
    $subject = Subject::where('school_id', $school->id)->sole();
    $category = StudentCategory::where('school_id', $school->id)->sole();
    foreach (['head_teacher', 'head_of_department', 'class_teacher'] as $key) {
        $definition = DesignationPermissions::definitions()[$key];
        $designation = Designation::create(['school_id' => $school->id, 'default_key' => $key,
            'name' => $definition['name'], 'permissions' => $definition['permissions']]);
        $user = User::factory()->create(['school_id' => $school->id, 'designation_id' => $designation->id,
            'role' => $definition['role'], 'name' => 'Fictional '.$definition['name'], 'email' => $key.'@curriculum.test',
            'password' => Hash::make('CurriculumTest2026!'), 'email_verified_at' => now()]);
        if ($key === 'class_teacher') {
            SchoolClass::where('school_id', $school->id)->where('sort_order', 3)->update(['class_teacher_user_id' => $user->id]);
        }
    }
    Auth::login(User::where('email', 'admin@curriculum.test')->sole());
    $workflow = app(Workflow::class);
    foreach (SchoolClass::where('school_id', $school->id)->orderBy('sort_order')->get() as $class) {
        $profile = Profile::where('school_id', $school->id)->where('framework', $class->sort_order <= 4 ? 'uce_cbc' : 'uace_aligned')->sole();
        foreach (range(2, 40) as $number) {
            $learner = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'term_id' => $term->id,
                'name' => 'Fictional Learner S'.$class->sort_order.' '.str_pad($number, 2, '0', STR_PAD_LEFT),
                'admission_no' => 'SIM-S'.$class->sort_order.'-'.$number, 'status' => 'active']);
            StudentEnrolment::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'student_id' => $learner->id,
                'term_id' => $term->id, 'student_category_id' => $category->id, 'status' => 'active', 'enrolled_at' => '2026-02-01']);
        }
        $workflow->bind($profile, $term->id, $class->id);
        $outcome = $workflow->outcome($profile, ['subject_id' => $subject->id, 'senior' => $class->sort_order, 'term_number' => 1,
            'code' => 'SIM-S'.$class->sort_order, 'topic' => 'SYNTHETIC workflow test; not official syllabus content',
            'outcome' => 'Explain a solution to a fictional school resource allocation problem.',
            'competency' => 'Synthetic reasoning task for application acceptance only.', 'source_url' => 'https://ncdc.go.ug/']);
        $rubric = ['key' => 'reasoning', 'label' => 'Synthetic reasoning criterion', 'maximum' => 10,
            'descriptor' => 'Test-only rubric; not a national assessment rule.'];
        if ($class->sort_order >= 5) {
            $construct = app(AdvancedWorkflow::class)->construct($profile, ['subject_id' => $subject->id,
                'code' => 'SIM-S'.$class->sort_order, 'title' => 'SYNTHETIC test construct', 'paper_number' => $class->sort_order - 4,
                'source_url' => 'https://ncdc.go.ug/', 'bands' => [
                    ['minimum' => 0, 'maximum' => 2, 'weight' => 1, 'descriptor' => 'Test band 1'],
                    ['minimum' => 3, 'maximum' => 4, 'weight' => 2, 'descriptor' => 'Test band 2'],
                    ['minimum' => 5, 'maximum' => 6, 'weight' => 3, 'descriptor' => 'Test band 3'],
                    ['minimum' => 7, 'maximum' => 8, 'weight' => 4, 'descriptor' => 'Test band 4'],
                    ['minimum' => 9, 'maximum' => 10, 'weight' => 5, 'descriptor' => 'Test band 5'],
                ]]);
            $rubric['construct_id'] = $construct->id;
        }
        Auth::login(User::where('email', 'teacher@curriculum.test')->sole());
        $assessment = $workflow->assessment($profile, ['term_id' => $term->id, 'school_class_id' => $class->id,
            'subject_id' => $subject->id, 'title' => 'SYNTHETIC S'.$class->sort_order.' acceptance cycle', 'kind' => 'aoi',
            'outcome_ids' => [$outcome->id], 'rubric' => [$rubric], 'questions' => [[
                'scenario' => 'A fictional class must allocate supplies among teams. This is test content.',
                'prompt' => 'Show and explain a fair allocation.', 'outcome_ids' => [$outcome->id], 'criterion_keys' => ['reasoning']]]]);
        foreach ($assessment->roster as $id) {
            $workflow->mark($assessment, $id, ['reasoning' => 7], 'Explain why your allocation is fair.',
                [$outcome->id => 2.5], 'Explains a calculation clearly.', 'Shares resources fairly.');
        }
        $workflow->transition($assessment, 'submit');
        Auth::login(User::where('email', 'reviewer@curriculum.test')->sole());
        $workflow->moderate($assessment, $assessment->roster[0], ['reasoning' => 8], 'Credit an additional valid explanation.', 1);
        Auth::login(User::where('email', 'head_teacher@curriculum.test')->sole());
        $workflow->transition($assessment, 'approve');
        $workflow->transition($assessment, 'publish');
        Auth::login(User::where('email', 'admin@curriculum.test')->sole());
    }
});
echo json_encode(['fictional' => true, 'learners' => Student::count(), 'published_assessments' => Assessment::where('status', 'published')->count(),
    'elapsed_seconds' => round(microtime(true) - $started, 3), 'verification' => 'application services; not browser acceptance or official content validation'], JSON_PRETTY_PRINT).PHP_EOL;
