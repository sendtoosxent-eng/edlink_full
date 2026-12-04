<?php

use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentCategory;
use App\Models\StudentEnrolment;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\Curriculum\Workflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== '/tmp/edlink-curriculum-browser.sqlite') {
    throw new RuntimeException('Browser fixture requires the dedicated temporary test database.');
}
if (School::count()) {
    throw new RuntimeException('Fixture refuses to overwrite an existing database.');
}
$school = School::create(['name' => 'Curriculum Browser Test School', 'slug' => 'curriculum-browser-test', 'school_number' => 'CBC-TEST', 'school_type' => 'secondary', 'license_status' => 'active']);
$term = Term::create(['school_id' => $school->id, 'name' => 'Term 1', 'term_number' => 1, 'year' => 2026, 'is_current' => true, 'status' => 'open', 'locked' => false]);
$category = StudentCategory::create(['school_id' => $school->id, 'name' => 'Day']);
$subject = Subject::create(['school_id' => $school->id, 'name' => 'Mathematics', 'code' => '456']);
$users = [];
foreach (['admin', 'reviewer', 'teacher', 'student', 'parent'] as $role) {
    $users[$role] = User::factory()->create(['school_id' => $school->id, 'name' => ucfirst($role).' Curriculum Test', 'role' => $role === 'reviewer' ? 'admin' : $role, 'email' => $role.'@curriculum.test', 'password' => Hash::make('CurriculumTest2026!'), 'email_verified_at' => now()]);
}
Auth::login($users['admin']);
$workflow = app(Workflow::class);
$lower = $workflow->profile(['name' => 'Lower Secondary 2026 Browser', 'framework' => 'uce_cbc', 'academic_year' => 2026, 'cohort' => 'Browser lower cohort', 'source_url' => 'https://ncdc.go.ug/', 'policy' => []]);
$advanced = $workflow->profile(['name' => 'Aligned Advanced 2026 Browser', 'framework' => 'uace_aligned', 'academic_year' => 2026, 'cohort' => 'Browser advanced cohort', 'source_url' => 'https://ncdc.go.ug/', 'policy' => []]);
foreach (range(1, 6) as $senior) {
    $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Senior '.$senior, 'education_stage' => $senior <= 4 ? 'lower_secondary' : 'advanced_level', 'sort_order' => $senior]);
    $student = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'term_id' => $term->id, 'name' => 'Browser Learner S'.$senior, 'admission_no' => 'BROWSER-S'.$senior, 'status' => 'active']);
    StudentEnrolment::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'term_id' => $term->id, 'student_id' => $student->id, 'student_category_id' => $category->id, 'enrolled_at' => '2026-02-01', 'status' => 'active']);
    DB::table('class_subjects')->insert(['school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id]);
    DB::table('staff_subjects')->insert(['school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'user_id' => $users['teacher']->id]);
    $profile = $senior <= 4 ? $lower : $advanced;
    $workflow->bind($profile, $term->id, $class->id);
    if ($senior === 3) {
        $users['student']->portalStudents()->attach($student->id, ['school_id' => $school->id]);
        $users['parent']->portalStudents()->attach($student->id, ['school_id' => $school->id]);
    }
}
echo "Created isolated S1–S6 browser fixtures. School CBC-TEST. No production data used.\n";
