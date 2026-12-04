<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\FeePayment;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StaffLeave;
use App\Models\Subject;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PublicDemoExperienceSeeder extends Seeder
{
    private const DEMO_START = '2026-12-01';

    private const DEMO_END = '2027-02-28';

    private const PERIODS = [
        ['08:00:00', '08:40:00'], ['08:50:00', '09:30:00'],
        ['09:50:00', '10:30:00'], ['10:40:00', '11:20:00'],
    ];

    public function run(): void
    {
        School::query()->where('is_demo', true)->with(['terms', 'classes'])->orderBy('id')->get()
            ->each(fn (School $school) => $this->seedSchool($school));

        $this->command?->info('Public demo schools enriched with synthetic data for December 2026 through February 2027.');
    }

    private function seedSchool(School $school): void
    {
        $term = $school->currentTerm() ?? Term::query()->where('school_id', $school->id)->orderByDesc('year')->orderByDesc('term_number')->first();
        if (! $term) {
            $term = Term::updateOrCreate(
                ['school_id' => $school->id, 'year' => now()->year, 'term_number' => 1],
                ['name' => 'Term 1', 'is_current' => true, 'status' => 'open', 'locked' => false],
            );
        }

        $classes = $school->classes()->orderBy('sort_order')->orderBy('id')->get();
        $subjects = Subject::query()->where('school_id', $school->id)->orderBy('id')->get();
        $students = Student::query()->where('school_id', $school->id)->where('status', 'active')->orderBy('id')->get();
        $staff = User::query()->where('school_id', $school->id)->whereIn('role', ['teacher', 'admin', 'bursar'])->where('employment_status', 'active')->orderBy('id')->get();
        $teacher = $staff->first(fn (User $user) => $user->role === 'teacher') ?? $staff->first();
        $admin = $staff->first(fn (User $user) => $user->role === 'admin') ?? $staff->first();
        $bursar = $staff->first(fn (User $user) => $user->role === 'bursar') ?? $staff->first();

        if (! $teacher || ! $admin || ! $bursar || $classes->isEmpty() || $subjects->isEmpty() || $students->isEmpty()) {
            $this->command?->warn("Skipped {$school->school_number}: seed public demo schools and role accounts first.");
            return;
        }

        DB::transaction(function () use ($school, $term, $classes, $subjects, $students, $staff, $teacher, $admin, $bursar) {
            $this->seedTimetables($school, $term, $classes, $subjects, $staff);
            $this->seedAttendance($school, $term, $students, $teacher);
            $this->seedStaffAttendance($school, $staff, $teacher);
            $this->seedLeave($school, $staff, $admin);
            $this->seedEventsAndNotices($school, $term);
            $this->seedActivities($school, $term, $classes, $subjects, $teacher);
            $this->seedFinance($school, $term, $students, $bursar);
            $this->seedExamsAndPerformance($school, $term, $classes, $subjects, $students, $teacher, $admin);
        });

        SchoolSetting::setValue($school->id, 'public_demo_experience_seeded_at', now()->toIso8601String());
        $this->command?->line("Seeded {$school->school_number} ({$school->school_type}): {$classes->count()} classes, four lessons per weekday and synthetic records from ".self::DEMO_START.' through '.self::DEMO_END.'.');
    }

    private function seedTimetables(School $school, Term $term, $classes, $subjects, $staff): void
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $type = $school->school_type;
        $labels = match ($type) {
            'kindergarten' => ['Early Literacy', 'Early Numeracy', 'Creative Play', 'Nature Discovery', 'Music and Movement', 'Story Circle'],
            'primary' => ['English', 'Mathematics', 'Science', 'Social Studies', 'Reading and Library', 'Physical Education'],
            'secondary' => ['English Language', 'Mathematics', 'Biology', 'Chemistry', 'Physics', 'History', 'Geography', 'Entrepreneurship'],
            'tertiary' => ['Workshop Practice', 'Technical Drawing', 'Computer Applications', 'Trade Theory', 'Entrepreneurship', 'Practical Assessment'],
            default => $subjects->pluck('name')->all(),
        };

        foreach ($classes as $classIndex => $class) {
            foreach ($days as $dayIndex => $day) {
                foreach (self::PERIODS as $periodIndex => [$start, $end]) {
                    $subjectName = $labels[($dayIndex * 2 + $periodIndex + $classIndex) % count($labels)];
                    $subject = $subjects->first(fn ($item) => mb_strtolower($item->name) === mb_strtolower($subjectName))
                        ?? $subjects[($dayIndex + $periodIndex + $classIndex) % $subjects->count()];
                    $assigned = $staff->where('role', 'teacher')->values();
                    $assignedTeacher = $assigned->isNotEmpty() ? $assigned[($dayIndex + $periodIndex + $classIndex) % $assigned->count()] : null;
                    DB::table('timetable_slots')->updateOrInsert(
                        ['school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $class->id, 'day_of_week' => $day, 'starts_at' => $start],
                        ['stream_id' => null, 'subject_id' => $subject->id, 'user_id' => $assignedTeacher?->id, 'ends_at' => $end, 'label' => $subjectName.' · Demo lesson', 'created_at' => now(), 'updated_at' => now()],
                    );
                }
            }
        }
    }

    private function seedAttendance(School $school, Term $term, $students, User $teacher): void
    {
        $from = Carbon::parse(self::DEMO_START)->startOfDay();
        $through = Carbon::parse(self::DEMO_END)->startOfDay();
        for ($date = $from->copy(); $date->lte($through); $date->addDay()) {
            if ($date->isWeekend()) continue;
            foreach ($students as $index => $student) {
                DB::table('attendance_records')->updateOrInsert(
                    ['student_id' => $student->id, 'attendance_date' => $date->toDateString(), 'session_key' => 'demo-register-'.$date->toDateString()],
                    ['school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $student->school_class_id, 'stream_id' => $student->stream_id, 'subject_id' => null,
                        'status' => $index % 19 === 0 && $date->day % 3 === 0 ? 'absent' : ($index % 11 === 0 && $date->day % 4 === 0 ? 'late' : 'present'),
                        'recorded_by' => $teacher->id, 'note' => 'Synthetic demo register for Dec 2026–Feb 2027, including future sample dates; not a real attendance record.', 'created_at' => $date->copy()->setTime(8, 0), 'updated_at' => $date->copy()->setTime(8, 0)],
                );
            }
        }
    }

    private function seedStaffAttendance(School $school, $staff, User $recorder): void
    {
        $from = Carbon::parse(self::DEMO_START)->startOfDay();
        $through = Carbon::parse(self::DEMO_END)->startOfDay();
        for ($date = $from->copy(); $date->lte($through); $date->addDay()) {
            if ($date->isWeekend()) continue;
            foreach ($staff as $index => $person) {
                DB::table('staff_attendance_records')->updateOrInsert(
                    ['user_id' => $person->id, 'attendance_date' => $date->toDateString()],
                    ['school_id' => $school->id, 'status' => $index % 13 === 0 && $date->day % 3 === 0 ? 'late' : 'present', 'note' => 'Synthetic staff attendance for Dec 2026–Feb 2027, including future sample dates.', 'recorded_by' => $recorder->id, 'created_at' => $date->copy()->setTime(8, 0), 'updated_at' => $date->copy()->setTime(8, 0)],
                );
            }
        }
    }

    private function seedLeave(School $school, $staff, User $approver): void
    {
        $teacher = $staff->first(fn (User $user) => $user->role === 'teacher');
        if (! $teacher) return;
        StaffLeave::updateOrCreate(
            ['school_id' => $school->id, 'user_id' => $teacher->id, 'starts_on' => '2026-12-14'],
            ['type' => 'Annual leave', 'ends_on' => '2026-12-16', 'status' => 'approved', 'reason' => 'Synthetic demo leave request for December 2026.', 'approved_by' => $approver->id],
        );
        StaffLeave::updateOrCreate(
            ['school_id' => $school->id, 'user_id' => $teacher->id, 'starts_on' => '2027-02-15'],
            ['type' => 'Personal leave', 'ends_on' => '2027-02-16', 'status' => 'approved', 'reason' => 'Synthetic demo leave request for February 2027.', 'approved_by' => $approver->id],
        );
        $secondTeacher = $staff->first(fn (User $user) => $user->role === 'teacher' && $user->id !== $teacher->id);
        if ($secondTeacher) {
            StaffLeave::updateOrCreate(
                ['school_id' => $school->id, 'user_id' => $secondTeacher->id, 'starts_on' => '2027-01-18'],
                ['type' => 'Sick leave', 'ends_on' => '2027-01-19', 'status' => 'pending', 'reason' => 'Synthetic pending leave request for January 2027 demonstration.', 'approved_by' => null],
            );
        }
    }

    private function seedEventsAndNotices(School $school, Term $term): void
    {
        foreach ([
            ['December Family Open Day', '2026-12-10', 'community', 'Meet teachers and explore student learning activities.'],
            ['December Sports and Skills Festival', '2026-12-18', 'sports', 'A sample school event for dashboard demonstrations.'],
            ['January School Welcome', '2027-01-11', 'community', 'Welcome learners and families for the new calendar year.'],
            ['January Parent Progress Meetings', '2027-01-25', 'academic', 'Families can review learner attendance and progress.'],
            ['February Learning Showcase', '2027-02-12', 'academic', 'Learners share projects and classroom activities.'],
            ['February Family Sports Day', '2027-02-23', 'sports', 'A sample school event for dashboard demonstrations.'],
        ] as [$title, $eventDate, $type, $description]) {
            DB::table('school_events')->updateOrInsert(
                ['school_id' => $school->id, 'title' => $title],
                ['term_id' => $term->id, 'event_date' => $eventDate, 'type' => $type, 'description' => $description.' Synthetic demo content.', 'created_at' => now(), 'updated_at' => now()],
            );
        }
        foreach ([
            ['Welcome to your demo school', 'Explore the timetable, attendance, finance and learner portal. All records are synthetic and no payments are real.', 'info'],
            ['Upcoming school activity', 'A sample family and learning event is coming up soon. Check your calendar for details.', 'info'],
        ] as [$title, $message, $type]) {
            DB::table('school_notifications')->updateOrInsert(
                ['school_id' => $school->id, 'user_id' => null, 'title' => $title],
                ['message' => $message, 'type' => $type, 'read_at' => null, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    private function seedActivities(School $school, Term $term, $classes, $subjects, User $teacher): void
    {
        $class = $classes->first();
        $subject = $subjects->first();
        $title = match ($school->school_type) {
            'kindergarten' => 'My learning journal', 'secondary' => 'Independent study task', 'tertiary' => 'Workshop safety reflection', default => 'Community learning activity',
        };
        foreach ([
            [$title.' · December', '2026-12-20'],
            [$title.' · January', '2027-01-22'],
            [$title.' · February', '2027-02-19'],
        ] as [$monthlyTitle, $dueAt]) {
            DB::table('homework_assignments')->updateOrInsert(
                ['school_id' => $school->id, 'title' => $monthlyTitle],
                ['term_id' => $term->id, 'teacher_id' => $teacher->id, 'school_class_id' => $class->id, 'stream_id' => null, 'subject_id' => $subject->id,
                    'instructions' => 'Complete this sample activity and share what you learned. Synthetic demo content for Dec 2026–Feb 2027.', 'maximum_score' => 20, 'due_at' => $dueAt, 'published_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    private function seedFinance(School $school, Term $term, $students, User $bursar): void
    {
        $accountId = DB::table('financial_accounts')->where('school_id', $school->id)->where('is_active', true)->orderBy('id')->value('id');
        if (! $accountId) return;
        $assessment = (float) (DB::table('fee_structures')->where('school_id', $school->id)->where('term_id', $term->id)->orderBy('id')->value('amount') ?? 500000);
        $months = [
            ['period' => '2026-12', 'paid_at' => '2026-12-15'],
            ['period' => '2027-01', 'paid_at' => '2027-01-15'],
            ['period' => '2027-02', 'paid_at' => '2027-02-15'],
        ];
        foreach ($months as $monthIndex => $month) {
            foreach ($students->take(12) as $index => $student) {
                $amount = round($assessment * ($index % 3 === 0 ? 0.75 : 0.4), 2);
                $transaction = 'DEMO-'.$school->school_number.'-FEE-'.$month['period'].'-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
                FeePayment::firstOrCreate(
                    ['school_id' => $school->id, 'transaction_id' => $transaction],
                    ['financial_account_id' => $accountId, 'student_id' => $student->id, 'term_id' => $term->id, 'amount' => $amount, 'method' => ['cash', 'mobile_money', 'bank'][($index + $monthIndex) % 3],
                        'bank_slip_number' => 'DEMO-SLIP-'.$month['period'].'-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT), 'notes' => 'Synthetic demo fee payment for '.$month['period'].'; future sample date where applicable; no money received.', 'recorded_by' => $bursar->id, 'paid_at' => Carbon::parse($month['paid_at'])->setTime(10, 0)],
                );
            }
        }

        $expenseRows = [
            ['2026-12', '2026-12-17', 'Utilities', 'Demo electricity and water', 'Demo utility provider', max(25000, round($assessment * 0.18, 2))],
            ['2027-01', '2027-01-20', 'Supplies', 'Demo classroom learning materials', 'Demo learning supplies', max(15000, round($assessment * 0.12, 2))],
            ['2027-02', '2027-02-18', 'Meals', 'Demo student meal supplies', 'Demo catering supplier', max(20000, round($assessment * 0.15, 2))],
        ];
        foreach ($expenseRows as [$period, $expenseDate, $category, $description, $payee, $amount]) {
            $reference = 'DEMO-'.$school->school_number.'-'.$period.'-EXP';
            Expense::firstOrCreate(
                ['school_id' => $school->id, 'reference_number' => $reference],
                ['financial_account_id' => $accountId, 'term_id' => $term->id, 'settlement_type' => 'immediate', 'category' => $category, 'payee' => $payee, 'amount' => $amount,
                    'description' => $description.' (synthetic demo only; future sample date where applicable; no purchase made)', 'expense_date' => $expenseDate, 'recorded_by' => $bursar->id],
            );
        }
    }

    private function seedExamsAndPerformance(School $school, Term $term, $classes, $subjects, $students, User $teacher, User $approver): void
    {
        $categoryId = DB::table('exam_categories')->where('school_id', $school->id)->where('name', 'Demo Term Assessment')->value('id');
        if (! $categoryId) {
            $categoryId = DB::table('exam_categories')->insertGetId([
                'school_id' => $school->id, 'name' => 'Demo Term Assessment', 'weight' => 100, 'sort_order' => 999,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach ($classes as $classIndex => $class) {
            $exam = \App\Models\Exam::firstOrCreate(
                ['school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $class->id, 'name' => 'Demo End of Term Assessment · Dec 2026'],
                ['exam_category_id' => $categoryId, 'stream_id' => null, 'status' => 'completed', 'completed_at' => '2026-12-11 16:00:00'],
            );
            foreach ($subjects as $subjectIndex => $subject) {
                $paper = \App\Models\ExamPaper::firstOrCreate(
                    ['exam_id' => $exam->id, 'subject_id' => $subject->id], ['maximum_score' => 100, 'weighting' => 1],
                );
                DB::table('exam_paper_submissions')->updateOrInsert(
                    ['exam_paper_id' => $paper->id],
                    ['status' => 'approved', 'submitted_by' => $teacher->id, 'submitted_at' => '2026-12-12 12:00:00',
                        'approved_by' => $approver->id, 'approved_at' => '2026-12-13 12:00:00', 'created_at' => now(), 'updated_at' => now()],
                );
                $classStudents = $students->where('school_class_id', $class->id)->values();
                foreach ($classStudents as $studentIndex => $student) {
                    $score = 48 + (($studentIndex * 13 + $subjectIndex * 7 + $classIndex * 5) % 51);
                    DB::table('exam_marks')->updateOrInsert(
                        ['exam_paper_id' => $paper->id, 'student_id' => $student->id],
                        ['score' => $score, 'entered_by' => $teacher->id, 'created_at' => now(), 'updated_at' => now()],
                    );
                }
            }
            $exam->update(['status' => 'completed', 'completed_at' => $exam->completed_at ?? '2026-12-11 16:00:00', 'published_at' => $exam->published_at ?? '2026-12-14 09:00:00', 'published_by' => $exam->published_by ?? $approver->id]);
        }
    }
}
