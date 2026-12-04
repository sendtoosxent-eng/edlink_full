<?php

/** Complete a learner/parent service cycle only in the previously expanded fictional fixture. */
use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Profile;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Curriculum\Readiness;
use App\Services\Curriculum\ReportingWorkflow;
use App\Services\Curriculum\Reports;
use App\Services\Curriculum\Workflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== '/tmp/edlink-curriculum-browser.sqlite') {
    throw new RuntimeException('Learner cycle requires the dedicated temporary database.');
}
$student = Student::where('admission_no', 'BROWSER-S3')->sole();
if ($student->school->school_number !== 'CBC-TEST' || Assessment::where('title', 'SYNTHETIC learner evidence cycle')->exists()) {
    throw new RuntimeException('Refuses an unknown school or an already completed learner cycle.');
}
$result = DB::transaction(function () use ($student) {
    $previous = Assessment::where('school_id', $student->school_id)->where('school_class_id', $student->school_class_id)->sole();
    $term = Term::findOrFail($previous->term_id);
    $workflow = app(Workflow::class);
    $actor = fn ($email) => User::where('school_id', $student->school_id)->where('email', $email.'@curriculum.test')->sole();
    Auth::login($actor('teacher'));
    $a = $workflow->assessment(Profile::findOrFail($previous->profile_id), [
        'term_id' => $term->id, 'school_class_id' => $previous->school_class_id, 'subject_id' => $previous->subject_id,
        'title' => 'SYNTHETIC learner evidence cycle', 'kind' => 'aoi', 'outcome_ids' => $previous->outcome_ids,
        'rubric' => $previous->rubric, 'questions' => $previous->questions,
    ]);
    Auth::login($actor('student'));
    $evidence = $workflow->evidence($a, $student->id, UploadedFile::fake()->createWithContent('fictional-learner-work.txt', 'Fictional learner solution: share the supplies equally, then explain the remainder.'), 'product', 'Synthetic work submitted by the linked learner.');
    Auth::login($actor('teacher'));
    foreach ($a->roster as $id) {
        $workflow->mark($a, $id, ['reasoning' => 7], 'Explain your remainder and check your calculation.', [$a->outcome_ids[0] => 2.5], 'Explains the solution.', 'Shares fairly.');
    }
    $workflow->transition($a, 'submit');
    Auth::login($actor('reviewer'));
    $workflow->moderate($a, $student->id, ['reasoning' => 8], 'The remainder explanation earns additional credit.', 1);
    Auth::login($actor('head_teacher'));
    $workflow->transition($a, 'approve');
    $workflow->transition($a, 'publish');
    $binding = Binding::where(['student_id' => $student->id, 'term_id' => $term->id])->sole();
    $review = app(ReportingWorkflow::class)->draft($binding, ['class_teacher' => 'Fictional cycle: continue explaining your reasoning.', 'head_teacher' => 'Fictional assessment cycle reviewed.', 'games_clubs' => 'Fictional mathematics club.', 'annual_run_ids' => []]);
    Auth::login($actor('reviewer'));
    app(ReportingWorkflow::class)->publish($review);
    Auth::login($actor('parent'));
    $report = app(Reports::class)->learner($student, $term);
    if (count($report['rows'][0]['attempts']) !== 2 || ! $report['evidence']->contains('id', $evidence->id)) {
        throw new RuntimeException('Linked parent did not receive both published assessments and learner evidence.');
    }
    Auth::login($actor('head_teacher'));
    $readiness = app(Readiness::class)->learner($binding);

    return ['fictional' => true, 'student_upload' => 'passed', 'teacher_marking' => 'passed', 'independent_moderation' => 'passed',
        'headteacher_approval_and_publication' => 'passed', 'independent_leadership_report_publication' => 'passed',
        'linked_parent_published_report_and_evidence' => 'passed', 'national_readiness' => $readiness,
        'verification' => 'application services; browser acceptance and external submission remain pending'];
});
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
