<?php

namespace App\Livewire;

use App\Models\Arrears;
use App\Models\AttendanceRecord;
use App\Models\CashPoolEntry;
use App\Models\Expense;
use App\Models\FeePayment;
use App\Models\SchoolEvent;
use App\Models\StudentEnrolment;
use App\Models\StudentFeeAdjustment;
use App\Support\TeacherAcademicScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class StaffWorkbench extends Component
{
    public function render()
    {
        $user = Auth::user();
        abort_if(in_array($user->role, ['parent', 'student'], true), 403);

        $school = $user->school;
        $term = $school->currentTerm();
        $designationName = $user->designation?->name ?? '';
        $isFinanceWorkspace = $user->role === 'bursar' || strcasecmp($designationName, 'Bursar') === 0;
        $isTeacherWorkspace = ! $isFinanceWorkspace && TeacherAcademicScope::isTeacher($user);

        $moduleDefinitions = [
            'messages' => ['Messages', 'messages.index'],
            'students' => ['Students & admissions', match (true) {
                $user->hasPermission('students.manage') => 'students.register',
                $user->hasPermission('students.view') => 'students.index',
                $user->hasPermission('students.activities') => 'students.activities',
                default => null,
            }],
            'finance' => ['Finance', match (true) {
                $user->hasPermission('finance.payments') => 'fee-payments.index',
                $user->hasPermission('finance.adjustments.approve') => 'fee-adjustments.index',
                $user->hasPermission('finance.expenses') => 'expenses.index',
                $user->hasPermission('finance.ledger') => 'terms.index',
                default => null,
            }],
            'attendance' => ['Attendance', match (true) {
                $user->hasPermission('attendance.daily') => 'attendance.index',
                $user->hasPermission('attendance.subject') => 'attendance.subject',
                default => 'attendance.reports',
            }],
            'academics' => ['Academics', match (true) {
                $user->hasPermission('academics.classes') => 'classes.index',
                $user->hasPermission('academics.subjects') => 'subjects.index',
                $user->hasPermission('academics.timetable') => 'timetable.index',
                $user->hasPermission('academics.events') => 'events.index',
                $user->hasPermission('academics.promotions') => 'promotions.index',
                default => null,
            }],
            'exams' => ['Exams & results', match (true) {
                $user->hasPermission('exams.marks') => 'exams.marks',
                $user->hasPermission('exams.results') => 'exams.results',
                default => 'exams.setup',
            }],
            'staff' => ['Staff', match (true) {
                $user->hasPermission('staff.directory') => 'staff.index',
                $user->hasPermission('staff.manage') => 'staff.register',
                $user->hasPermission('staff.payroll') => 'payroll.index',
                $user->hasPermission('staff.attendance') => 'staff.attendance',
                $user->hasPermission('staff.leaves') => 'leaves.index',
                $user->hasPermission('staff.designations') => 'designations.index',
                default => null,
            }],
            'parents' => ['Parents & communication', $user->hasPermission('parents.manage') ? 'parents.index' : 'communications.index'],
            'reports' => ['Reports', 'reports.index'],
            'settings' => ['Settings', 'settings.index'],
        ];
        $visibleModules = collect($moduleDefinitions)->filter(fn ($definition, $module) => $definition[1] && $user->hasModuleAccess($module));

        $finance = [];
        if ($isFinanceWorkspace) {
            $expectedFees = $term ? (float) StudentEnrolment::where('student_enrolments.school_id', $school->id)
                ->where('student_enrolments.term_id', $term->id)
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->sum('base_fee_amount') : 0;
            if ($term) {
                $expectedFees -= (float) StudentFeeAdjustment::where('school_id', $school->id)
                    ->where('term_id', $term->id)->where('status', 'approved')
                    ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                    ->sum('amount');
                $expectedFees = max(0, $expectedFees);
            }
            $arrears = $term ? (float) Arrears::where('school_id', $school->id)->where('applied_term_id', $term->id)
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->sum('amount') : 0;
            $income = $term ? (float) FeePayment::posted()->where('school_id', $school->id)->where('term_id', $term->id)
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->sum('amount') : 0;
            $expenses = $term ? (float) Expense::posted()->where('school_id', $school->id)->where('term_id', $term->id)->sum('amount') : 0;
            $credits = (float) CashPoolEntry::where('school_id', $school->id)->when($term, fn ($q) => $q->where('term_id', $term->id))->where('direction', 'credit')->sum('amount');
            $debits = (float) CashPoolEntry::where('school_id', $school->id)->when($term, fn ($q) => $q->where('term_id', $term->id))->where('direction', 'debit')->sum('amount');
            $months = collect(range(5, 0))->map(fn ($offset) => now()->subMonths($offset)->startOfMonth());
            $monthExpression = match (DB::getDriverName()) {
                'pgsql' => "to_char(paid_at, 'YYYY-MM')",
                'mysql', 'mariadb' => "DATE_FORMAT(paid_at, '%Y-%m')",
                default => "strftime('%Y-%m', paid_at)",
            };
            $expenseMonthExpression = str_replace('paid_at', 'expense_date', $monthExpression);
            $payments = FeePayment::posted()->where('school_id', $school->id)->where('paid_at', '>=', $months->first())
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->selectRaw("{$monthExpression} as period, SUM(amount) as total")->groupBy('period')->pluck('total', 'period');
            $expenseRows = Expense::posted()->where('school_id', $school->id)->where('expense_date', '>=', $months->first())
                ->selectRaw("{$expenseMonthExpression} as period, SUM(amount) as total")->groupBy('period')->pluck('total', 'period');

            $finance = [
                'expected' => $expectedFees + $arrears, 'income' => $income, 'expenses' => $expenses,
                'outstanding' => max(0, $expectedFees + $arrears - $income), 'poolBalance' => $credits - $debits, 'net' => $income - $expenses,
                'labels' => $months->map(fn ($month) => $month->format('M Y'))->values(),
                'incomeSeries' => $months->map(fn ($month) => (float) ($payments[$month->format('Y-m')] ?? 0))->values(),
                'expenseSeries' => $months->map(fn ($month) => (float) ($expenseRows[$month->format('Y-m')] ?? 0))->values(),
                'recentPayments' => FeePayment::posted()->with('student:id,name')->where('school_id', $school->id)->latest('paid_at')->take(6)->get(),
                'recentExpenses' => Expense::posted()->where('school_id', $school->id)->latest('expense_date')->take(6)->get(),
            ];
        }

        $teacher = [];
        if ($isTeacherWorkspace) {
            $subjectNames = DB::table('subjects')->where('school_id', $school->id)->get(['id', 'name', 'code'])->keyBy('id');
            $classNames = DB::table('school_classes')->where('school_id', $school->id)->pluck('name', 'id');
            $assignments = TeacherAcademicScope::subjectAssignments($user, $term?->id)
                ->map(function ($assignment) use ($subjectNames, $classNames) {
                    $subject = $subjectNames->get($assignment->subject_id);

                    return (object) [
                        'subject_id' => (int) $assignment->subject_id,
                        'school_class_id' => (int) $assignment->school_class_id,
                        'subject' => $subject?->name,
                        'code' => $subject?->code,
                        'class' => $classNames[$assignment->school_class_id] ?? null,
                    ];
                })->sortBy('subject')->values();

            $classTeacherClasses = DB::table('school_classes')
                ->where('school_id', $school->id)
                ->whereIn('id', TeacherAcademicScope::classIds($user))
                ->orderBy('name')
                ->get(['id', 'name']);

            $pendingAttendance = collect();
            if ($term && ! $user->isOnLeave()) {
                $today = today()->toDateString();
                $dailyAttendanceClasses = AttendanceRecord::where('school_id', $school->id)
                    ->where('term_id', $term->id)->whereDate('attendance_date', $today)
                    ->where('session_key', 'daily')->whereNull('subject_id')
                    ->whereIn('school_class_id', $classTeacherClasses->pluck('id'))->pluck('school_class_id')->unique();

                foreach ($classTeacherClasses->reject(fn ($class) => $dailyAttendanceClasses->contains($class->id)) as $class) {
                    $pendingAttendance->push(['type' => 'class', 'label' => $class->name, 'url' => route('attendance.index')]);
                }

                $subjectAttendancePairs = AttendanceRecord::where('school_id', $school->id)
                    ->where('term_id', $term->id)->whereDate('attendance_date', $today)
                    ->whereNotNull('subject_id')->get(['school_class_id', 'subject_id'])
                    ->map(fn ($record) => $record->school_class_id.':'.$record->subject_id)->unique();
                foreach ($assignments as $assignment) {
                    $pair = $assignment->school_class_id.':'.$assignment->subject_id;
                    if (! $subjectAttendancePairs->contains($pair)) {
                        $pendingAttendance->push(['type' => 'subject', 'label' => $assignment->subject.' · '.$assignment->class, 'url' => route('attendance.subject')]);
                    }
                }
                $pendingAttendance = $pendingAttendance->unique(fn ($item) => $item['type'].':'.$item['label'])->values();
            }
            $classIds = $assignments->pluck('school_class_id')
                ->concat($classTeacherClasses->pluck('id'))
                ->filter()->unique()->values();
            $days = collect(range(6, 0))->map(fn ($offset) => now()->subDays($offset)->startOfDay());
            $attendance = AttendanceRecord::where('school_id', $school->id)->where('recorded_by', $user->id)
                ->when($term, fn ($query) => $query->where('term_id', $term->id))
                ->whereDate('attendance_date', '>=', $days->first())->get();

            $performance = DB::table('exam_marks')
                ->join('exam_papers', 'exam_papers.id', '=', 'exam_marks.exam_paper_id')
                ->join('exams', 'exams.id', '=', 'exam_papers.exam_id')
                ->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')
                ->where('exams.school_id', $school->id)
                ->when($term, fn ($query) => $query->where('exams.term_id', $term->id))
                ->whereExists(function ($query) use ($user, $term) {
                    $query->selectRaw('1')->from('staff_subjects')
                        ->whereColumn('staff_subjects.subject_id', 'exam_papers.subject_id')
                        ->whereColumn('staff_subjects.school_class_id', 'exams.school_class_id')
                        ->whereIn('staff_subjects.user_id', TeacherAcademicScope::teachingOwnerIds($user))
                        ->when($term, fn ($q) => $q->where(fn ($scope) => $scope->where('staff_subjects.term_id', $term->id)->orWhereNull('staff_subjects.term_id')));
                })
                ->whereNotNull('exam_marks.score')
                ->selectRaw('subjects.name, ROUND(AVG(exam_marks.score / exam_papers.maximum_score * 100), 1) as average')
                ->groupBy('subjects.id', 'subjects.name')->orderBy('subjects.name')->get();

            $pendingPapers = DB::table('exam_papers')
                ->join('exams', 'exams.id', '=', 'exam_papers.exam_id')
                ->leftJoin('exam_paper_submissions', 'exam_paper_submissions.exam_paper_id', '=', 'exam_papers.id')
                ->where('exams.school_id', $school->id)
                ->when($term, fn ($query) => $query->where('exams.term_id', $term->id))
                ->whereExists(function ($query) use ($user, $term) {
                    $query->selectRaw('1')->from('staff_subjects')
                        ->whereColumn('staff_subjects.subject_id', 'exam_papers.subject_id')
                        ->whereColumn('staff_subjects.school_class_id', 'exams.school_class_id')
                        ->whereIn('staff_subjects.user_id', TeacherAcademicScope::teachingOwnerIds($user))
                        ->when($term, fn ($q) => $q->where(fn ($scope) => $scope->where('staff_subjects.term_id', $term->id)->orWhereNull('staff_subjects.term_id')));
                })
                ->where(fn ($query) => $query->whereNull('exam_paper_submissions.id')->orWhereIn('exam_paper_submissions.status', ['draft', 'rejected']))
                ->count();

            $todayLessons = DB::table('timetable_slots')
                ->leftJoin('subjects', 'subjects.id', '=', 'timetable_slots.subject_id')
                ->leftJoin('school_classes', 'school_classes.id', '=', 'timetable_slots.school_class_id')
                ->leftJoin('streams', 'streams.id', '=', 'timetable_slots.stream_id')
                ->where('timetable_slots.school_id', $school->id)
                ->where(function ($query) use ($user, $assignments, $classTeacherClasses) {
                    // Prefer the explicit teacher/cover assignment. Older timetable
                    // rows may not have a user_id, so resolve those from the
                    // teacher's subject allocation or class-teacher responsibility.
                    $query->where(function ($assigned) use ($user) {
                        $assigned->whereIn('timetable_slots.user_id', TeacherAcademicScope::teachingOwnerIds($user))
                            ->whereNotExists(function ($cover) use ($user) {
                                $cover->selectRaw('1')->from('lesson_cover_assignments')
                                    ->whereColumn('lesson_cover_assignments.timetable_slot_id', 'timetable_slots.id')
                                    ->whereDate('lesson_cover_assignments.lesson_date', today())
                                    ->where('lesson_cover_assignments.status', 'active')
                                    ->where('lesson_cover_assignments.replacement_teacher_id', '!=', $user->id);
                            });
                    })->orWhereExists(function ($cover) use ($user) {
                        $cover->selectRaw('1')->from('lesson_cover_assignments')
                            ->whereColumn('lesson_cover_assignments.timetable_slot_id', 'timetable_slots.id')
                            ->whereDate('lesson_cover_assignments.lesson_date', today())
                            ->where('lesson_cover_assignments.status', 'active')
                            ->where('lesson_cover_assignments.replacement_teacher_id', $user->id);
                    });

                    if ($assignments->isNotEmpty() || $classTeacherClasses->isNotEmpty()) {
                        $query->orWhere(function ($unassigned) use ($assignments, $classTeacherClasses) {
                            $unassigned->whereNull('timetable_slots.user_id')->where(function ($scope) use ($assignments, $classTeacherClasses) {
                                foreach ($assignments as $assignment) {
                                    $scope->orWhere(function ($pair) use ($assignment) {
                                        $pair->where('timetable_slots.school_class_id', $assignment->school_class_id)
                                            ->where('timetable_slots.subject_id', $assignment->subject_id);
                                    });
                                }

                                if ($classTeacherClasses->isNotEmpty()) {
                                    $scope->orWhereIn('timetable_slots.school_class_id', $classTeacherClasses->pluck('id'));
                                }
                            });
                        });
                    }
                })
                ->when($term, fn ($query) => $query->where('timetable_slots.term_id', $term->id))
                ->where('timetable_slots.day_of_week', now()->format('l'))->orderBy('timetable_slots.starts_at')
                ->get(['timetable_slots.starts_at', 'timetable_slots.ends_at', 'timetable_slots.label', 'subjects.name as subject', 'school_classes.name as class', 'streams.name as stream']);

            $clock = now();
            $nextLesson = $todayLessons->map(function ($lesson) use ($clock) {
                $lesson->starts_at_iso = $clock->copy()->setTimeFromTimeString($lesson->starts_at)->toIso8601String();
                $lesson->ends_at_iso = $clock->copy()->setTimeFromTimeString($lesson->ends_at)->toIso8601String();
                $lesson->is_in_progress = $clock->betweenIncluded(
                    $clock->copy()->setTimeFromTimeString($lesson->starts_at),
                    $clock->copy()->setTimeFromTimeString($lesson->ends_at)
                );

                return $lesson;
            })->first(fn ($lesson) => $lesson->is_in_progress || $clock->lt($clock->copy()->setTimeFromTimeString($lesson->starts_at)));

            $teacher = [
                'covers' => TeacherAcademicScope::covers($user)->with(['leave', 'fromUser'])->get(),
                'assignments' => $assignments, 'subjects' => $assignments->pluck('subject_id')->unique()->count(), 'classes' => $classIds->count(),
                'classTeacherClasses' => $classTeacherClasses,
                'pendingAttendance' => $pendingAttendance,
                'learners' => $classIds->isEmpty() ? 0 : DB::table('students')->where('school_id', $school->id)->where('status', 'active')->whereIn('school_class_id', $classIds)->count(),
                'lessonsToday' => $todayLessons->count(), 'todayLessons' => $todayLessons, 'attendanceToday' => $attendance->filter(fn ($row) => $row->attendance_date?->isToday())->count(),
                'nextLesson' => $nextLesson,
                'pendingPapers' => $pendingPapers, 'attendanceLabels' => $days->map(fn ($day) => $day->format('D'))->values(),
                'presentSeries' => $days->map(fn ($day) => $attendance->filter(fn ($row) => $row->attendance_date?->isSameDay($day))->whereIn('status', ['present', 'late'])->count())->values(),
                'absentSeries' => $days->map(fn ($day) => $attendance->filter(fn ($row) => $row->attendance_date?->isSameDay($day))->where('status', 'absent')->count())->values(),
                'performanceLabels' => $performance->pluck('name')->values(), 'performanceSeries' => $performance->pluck('average')->map(fn ($value) => (float) $value)->values(),
            ];
        }

        $events = SchoolEvent::where('school_id', $school->id)->whereDate('event_date', '>=', today())->orderBy('event_date')->take(4)->get();
        $pageTitle = $isFinanceWorkspace ? 'Bursar Dashboard' : ($isTeacherWorkspace ? 'Teacher Dashboard' : 'Staff Workbench');

        return view('livewire.staff-workbench', compact('school', 'term', 'isFinanceWorkspace', 'isTeacherWorkspace', 'visibleModules', 'finance', 'teacher', 'events'), compact('pageTitle'));
    }
}
