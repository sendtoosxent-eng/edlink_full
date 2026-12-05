<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\NotificationVisibility;

use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamPaper;
use App\Models\FeePayment;
use App\Models\HomeworkAssignment;
use App\Models\SchoolSetting;
use App\Models\StaffLeave;
use App\Services\StudentSubjectSelectionService;
use App\Support\MobileAccess;
use App\Support\MobileTeacherWorkspace;
use App\Support\TeacherAcademicScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MobileDataController extends ApiController
{
    private function student(Request $request)
    {
        return in_array($request->user()->role, ['student', 'parent'], true)
            ? MobileAccess::student($request->user(), $request->integer('student_id') ?: null) : null;
    }

    public function dashboard(Request $request)
    {
        $user = $request->user()->load('school');
        $student = $this->student($request);
        $term = $user->school->currentTerm();
        $today = now()->format('l');
        $slots = $this->slotQuery($request, $student)->where('day_of_week', $today)->orderBy('starts_at')->get();
        $absences = $user->role === 'teacher'
            ? DB::table('lesson_absence_reports')->where('school_id', $user->school_id)->where('user_id', $user->id)
                ->whereDate('lesson_date', today())->whereIn('timetable_slot_id', $slots->pluck('id'))->pluck('created_at', 'timetable_slot_id')
            : collect();
        $slots->each(function ($slot) use ($absences) {
            $slot->absence_reported_at = $absences->get($slot->id);
            $slot->starts_at_iso = now()->setTimeFromTimeString($slot->starts_at)->toIso8601String();
            $slot->ends_at_iso = now()->setTimeFromTimeString($slot->ends_at)->toIso8601String();
        });
        $homework = $this->homeworkQuery($request, $student)->orderBy('due_at')->limit(4)->get();
        $attendance = $student ? DB::table('attendance_records')->where('school_id', $user->school_id)
            ->where('student_id', $student->id)->selectRaw('status, count(*) total')->groupBy('status')->pluck('total', 'status') : collect();
        $workspace = TeacherAcademicScope::isTeacher($user) ? MobileTeacherWorkspace::forUser($user) : null;
        $analytics = $student
            ? $this->studentAnalytics($request, $user, $student, $term)
            : $this->teacherAnalytics($request, $user, $term, count($workspace['pending_results'] ?? []));

        return $this->ok([
            'date' => today()->toDateString(),
            'current_term' => $term ? ['name' => $term->name, 'year' => $term->year, 'is_open' => $term->isOpen()] : null,
            'student' => $student ? $this->studentPayload($student) : null,
            'today_timetable' => $slots,
            'next_lesson' => $slots->first(fn ($slot) => $slot->ends_at > now()->format('H:i:s')),
            'homework' => $homework,
            'attendance' => $attendance,
            'events' => DB::table('school_events')->where('school_id', $user->school_id)->whereDate('event_date', '>=', today())->orderBy('event_date')->limit(4)->get(),
            'analytics' => $analytics,
            'teacher_workspace' => $workspace,
        ], ['generated_at' => now()->toISOString()]);
    }

    private function studentAnalytics(Request $request, $user, $student, $term): array
    {
        $days = collect(range(6, 0))->map(fn ($offset) => now()->subDays($offset));
        $attendance = DB::table('attendance_records')->where('school_id', $user->school_id)
            ->where('student_id', $student->id)
            ->when($term, fn ($query) => $query->where('term_id', $term->id))
            ->whereDate('attendance_date', '>=', $days->first()->toDateString())
            ->get(['attendance_date', 'status']);
        $performance = $term ? DB::table('exam_marks')
            ->join('exam_papers', 'exam_papers.id', '=', 'exam_marks.exam_paper_id')
            ->join('exams', 'exams.id', '=', 'exam_papers.exam_id')
            ->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')
            ->where('exam_marks.student_id', $student->id)
            ->where('exams.school_id', $user->school_id)
            ->where('exams.term_id', $term->id)
            ->whereNotNull('exams.published_at')
            ->whereNotNull('exam_marks.score')
            ->selectRaw('subjects.name, ROUND(AVG(exam_marks.score / exam_papers.maximum_score * 100), 1) as average')
            ->groupBy('subjects.id', 'subjects.name')->orderByDesc('average')->limit(6)->get() : collect();

        return [
            'attendance_labels' => $days->map(fn ($day) => $day->format('D'))->values(),
            'present_series' => $days->map(fn ($day) => $attendance->where('attendance_date', $day->toDateString())->whereIn('status', ['present', 'late'])->count())->values(),
            'absent_series' => $days->map(fn ($day) => $attendance->where('attendance_date', $day->toDateString())->where('status', 'absent')->count())->values(),
            'performance_labels' => $performance->pluck('name')->values(),
            'performance_series' => $performance->pluck('average')->map(fn ($value) => (float) $value)->values(),
            'stats' => [
                'lessons_today' => $this->slotQuery($request, $student)->where('day_of_week', now()->format('l'))->count(),
                'homework' => $this->homeworkQuery($request, $student)->count(),
                'published_results' => DB::table('exams')->where('school_id', $user->school_id)->where('school_class_id', $student->school_class_id)->whereNotNull('published_at')->count(),
                'upcoming_events' => DB::table('school_events')->where('school_id', $user->school_id)->whereDate('event_date', '>=', today())->count(),
            ],
        ];
    }

    private function teacherAnalytics(Request $request, $user, $term, int $pendingMarks = 0): array
    {
        $assignments = TeacherAcademicScope::subjectAssignments($user, $term?->id);
        $classIds = TeacherAcademicScope::academicClassIds($user, $term?->id);
        $days = collect(range(6, 0))->map(fn ($offset) => now()->subDays($offset));
        $attendance = DB::table('attendance_records')->where('school_id', $user->school_id)
            ->where('recorded_by', $user->id)
            ->when($term, fn ($query) => $query->where('term_id', $term->id))
            ->whereDate('attendance_date', '>=', $days->first()->toDateString())
            ->get(['attendance_date', 'status']);
        $performance = $term ? DB::table('exam_marks')
            ->join('exam_papers', 'exam_papers.id', '=', 'exam_marks.exam_paper_id')
            ->join('exams', 'exams.id', '=', 'exam_papers.exam_id')
            ->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')
            ->where('exams.school_id', $user->school_id)->where('exams.term_id', $term->id)
            ->where(function ($query) use ($assignments) {
                $query->whereRaw('1 = 0');
                foreach ($assignments as $assignment) {
                    $query->orWhere(fn ($pair) => $pair->where('exams.school_class_id', $assignment->school_class_id)->where('exam_papers.subject_id', $assignment->subject_id));
                }
            })
            ->whereNotNull('exam_marks.score')
            ->where('exam_papers.maximum_score', '>', 0)
            ->selectRaw('subjects.name, ROUND(AVG(exam_marks.score / exam_papers.maximum_score * 100), 1) as average')
            ->groupBy('subjects.id', 'subjects.name')->orderBy('subjects.name')->get() : collect();


        return [
            'attendance_labels' => $days->map(fn ($day) => $day->format('D'))->values(),
            'present_series' => $days->map(fn ($day) => $attendance->where('attendance_date', $day->toDateString())->whereIn('status', ['present', 'late'])->count())->values(),
            'absent_series' => $days->map(fn ($day) => $attendance->where('attendance_date', $day->toDateString())->where('status', 'absent')->count())->values(),
            'performance_labels' => $performance->pluck('name')->values(),
            'performance_series' => $performance->pluck('average')->map(fn ($value) => (float) $value)->values(),
            'stats' => [
                'classes' => $classIds->count(),
                'subjects' => $assignments->pluck('subject_id')->unique()->count(),
                'attendance_today' => $attendance->where('attendance_date', today()->toDateString())->count(),
                'attendance_records' => $attendance->count(),
                'pending_marks' => $pendingMarks,
                'learners' => $classIds->isEmpty() ? 0 : DB::table('students')->where('school_id', $user->school_id)->where('status', 'active')->whereIn('school_class_id', $classIds)->count(),
                'lessons_today' => $this->slotQuery($request, null)->where('day_of_week', now()->format('l'))->count(),
                'homework' => $this->homeworkQuery($request, null)->count(),
            ],
        ];
    }

    public function timetable(Request $request)
    {
        return $this->ok($this->slotQuery($request, $this->student($request))
            ->orderByRaw("CASE day_of_week WHEN 'Monday' THEN 1 WHEN 'Tuesday' THEN 2 WHEN 'Wednesday' THEN 3 WHEN 'Thursday' THEN 4 WHEN 'Friday' THEN 5 WHEN 'Saturday' THEN 6 ELSE 7 END")
            ->orderBy('starts_at')->get());
    }

    public function events(Request $request)
    {
        return $this->ok(DB::table('school_events')->where('school_id', $request->user()->school_id)
            ->whereDate('event_date', '>=', today())->orderBy('event_date')->paginate(20));
    }

    public function announcements(Request $request)
    {
        $role = $request->user()->role;

        return $this->ok(Announcement::where('school_id', $request->user()->school_id)->whereNotNull('sent_at')
            ->whereIn('target_audience', ['all', $role, $role.'s'])->latest('sent_at')->paginate(20));
    }

    public function notifications(Request $request)
    {
        $user = $request->user();
        $studentId = $request->integer('student_id') ?: null;
        if ($studentId) {
            MobileAccess::student($user, $studentId);
        }

        $query = NotificationVisibility::forUser($user, 'notifications')
            ->leftJoin('school_notification_reads as reads', function ($join) use ($user): void {
                $join->on('reads.school_notification_id', '=', 'notifications.id')->where('reads.user_id', $user->id);
            })
            ->where('notifications.school_id', $user->school_id)
            ->where(fn ($builder) => $builder->whereNull('notifications.user_id')->orWhere('notifications.user_id', $user->id))
            ->when($studentId, fn ($builder) => $builder->where(fn ($items) => $items->whereNull('notifications.student_id')->orWhere('notifications.student_id', $studentId)))
            ->latest('notifications.created_at');

        $unreadCount = (clone $query)->whereNull('reads.read_at')->count();
        $notifications = $query->paginate(30, ['notifications.id', 'notifications.student_id', 'notifications.title',
            'notifications.message', 'notifications.type', 'notifications.category', 'notifications.attachment_name',
            'notifications.attachment_path', 'notifications.created_at', 'reads.read_at']);

        return $this->ok($notifications, ['unread_count' => $unreadCount]);
    }

    public function markNotificationsRead(Request $request)
    {
        $data = $request->validate(['notification_ids' => ['nullable', 'array'], 'notification_ids.*' => ['integer']]);
        $user = $request->user();
        $ids = NotificationVisibility::forUser($user)->where('school_id', $user->school_id)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->when(! empty($data['notification_ids']), fn ($query) => $query->whereIn('id', $data['notification_ids']))->pluck('id');
        foreach ($ids as $id) {
            DB::table('school_notification_reads')->updateOrInsert(
                ['school_notification_id' => $id, 'user_id' => $user->id],
                ['read_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        }

        return $this->ok(['read' => $ids->count()]);
    }

    public function children(Request $request)
    {
        abort_unless($request->user()->role === 'parent', 403);

        return $this->ok($request->user()->portalStudents()->where('students.school_id', $request->user()->school_id)
            ->with(['schoolClass:id,name', 'stream:id,name'])->get()->map(fn ($student) => $this->studentPayload($student)));
    }

    public function results(Request $request)
    {
        $student = MobileAccess::student($request->user(), $request->integer('student_id') ?: null);
        $enrolments = $student->enrolments()->get(['term_id', 'school_class_id', 'stream_id'])->keyBy('term_id');
        $feeRule = SchoolSetting::where(['school_id' => $request->user()->school_id, 'key' => 'results_fee_clearance_required'])->value('value') === 'enabled';
        $exams = Exam::query()->where('school_id', $request->user()->school_id)
            ->whereNotNull('published_at')->with(['term:id,name,year', 'schoolClass:id,name,education_stage', 'category:id,name', 'papers.subject:id,name,code'])
            ->latest('published_at')->get()
            ->filter(function (Exam $exam) use ($student, $enrolments, $feeRule) {
                $enrolment = $enrolments->get($exam->term_id);
                $classId = $enrolment?->school_class_id ?? $student->school_class_id;
                $streamId = $enrolment?->stream_id ?? $student->stream_id;

                return $exam->school_class_id === $classId
                    && (! $exam->stream_id || $exam->stream_id === $streamId)
                    && (! $feeRule || $student->balance($exam->term) <= 0);
            })->map(function ($exam) use ($student) {
                $approvedPaperIds = DB::table('exam_paper_submissions')->where('status', 'approved')->whereIn('exam_paper_id', $exam->papers->pluck('id'))->pluck('exam_paper_id');
                $exam->setRelation('papers', $exam->papers->whereIn('id', $approvedPaperIds)->values());
                if (StudentSubjectSelectionService::classUsesIndividualSelection($exam->schoolClass)) {
                    $selected = $student->subjectSelections()->where('term_id', $exam->term_id)->pluck('subject_id');
                    if ($selected->isNotEmpty()) {
                        $exam->setRelation('papers', $exam->papers->whereIn('subject_id', $selected)->values());
                    }
                }
                $marks = DB::table('exam_marks')->where('student_id', $student->id)->whereIn('exam_paper_id', $exam->papers->pluck('id'))->get()->keyBy('exam_paper_id');
                $percentages = $exam->papers->map(function ($paper) use ($marks) {
                    $score = $marks->get($paper->id)?->score;

                    return $score !== null && (float) $paper->maximum_score > 0 ? (float) $score / (float) $paper->maximum_score * 100 : null;
                })->filter(fn ($value) => $value !== null);

                return ['id' => $exam->id, 'name' => $exam->name, 'term' => trim(($exam->term?->name ?? '').' '.($exam->term?->year ?? '')), 'category' => $exam->category?->name, 'published_at' => $exam->published_at,
                    'average' => $percentages->isEmpty() ? null : round($percentages->avg(), 2),
                    'papers' => $exam->papers->map(fn ($paper) => ['id' => $paper->id, 'subject' => $paper->subject?->name, 'score' => $marks->get($paper->id)?->score, 'maximum_score' => $paper->maximum_score])];
            })->values();

        return $this->ok($exams);
    }

    public function payments(Request $request)
    {
        $student = MobileAccess::student($request->user(), $request->integer('student_id') ?: null);
        $term = $request->user()->school->currentTerm();
        $payments = $term ? $student->postedFeePayments()->where('term_id', $term->id)
            ->latest('paid_at')->get(['id', 'amount', 'method', 'transaction_id', 'bank_slip_number', 'paid_at']) : collect();

        return $this->ok([
            'student' => $this->studentPayload($student),
            'term' => $term?->name,
            'summary' => [
                'due' => $student->totalDue($term),
                'paid' => $student->totalPaid($term),
                'balance' => $student->balance($term),
            ],
            'payments' => $payments,
        ]);
    }

    public function paymentReceipt(Request $request, FeePayment $payment)
    {
        $user = $request->user();
        abort_unless($user->role === 'parent' && $payment->school_id === $user->school_id, 404);
        MobileAccess::student($user, $payment->student_id);
        abort_unless(DB::table('finance_ledger_entries')->where([
            'source_type' => FeePayment::class, 'source_id' => $payment->id, 'status' => 'posted',
        ])->exists(), 404);

        $payment->load(['school', 'student.schoolClass', 'term', 'recordedBy']);
        $reference = $payment->transaction_id ?: $payment->bank_slip_number ?: $payment->id;
        $pdf = Pdf::loadView('pdf.payment-receipt', [
            'payment' => $payment, 'school' => $payment->school, 'student' => $payment->student,
            'term' => $payment->term, 'pdfMode' => true,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('receipt-'.$reference.'.pdf');
    }

    public function activities(Request $request)
    {
        $user = $request->user();
        abort_unless(TeacherAcademicScope::isTeacher($user), 403);
        $houses = DB::table('student_houses')->where('school_id', $user->school_id)->where('patron_user_id', $user->id)->get();
        $clubs = DB::table('student_clubs')->where('school_id', $user->school_id)->where('patron_user_id', $user->id)->get();

        return $this->ok(['houses' => $houses, 'clubs' => $clubs]);
    }

    public function leaveRequests(Request $request)
    {
        abort_unless(TeacherAcademicScope::isTeacher($request->user()), 403);

        return $this->ok(StaffLeave::where('school_id', $request->user()->school_id)
            ->where('user_id', $request->user()->id)->latest()->get());
    }

    public function storeLeaveRequest(Request $request)
    {
        abort_unless(TeacherAcademicScope::isTeacher($request->user()), 403);
        $data = $request->validate([
            'type' => ['required', 'string', 'max:80'],
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $overlap = StaffLeave::where('school_id', $request->user()->school_id)->where('user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'approved'])->whereDate('starts_on', '<=', $data['ends_on'])->whereDate('ends_on', '>=', $data['starts_on'])->exists();
        abort_if($overlap, 422, 'You already have a pending or approved leave request for these dates.');
        $leave = StaffLeave::create($data + ['school_id' => $request->user()->school_id, 'user_id' => $request->user()->id, 'status' => 'pending']);
        AuditLog::record($request->user()->school_id, 'mobile.leave.requested', $leave);

        return $this->ok($leave);
    }

    public function teachingAssignments(Request $request)
    {
        $user = $request->user();
        abort_unless(TeacherAcademicScope::isTeacher($user), 403);
        $termId = $user->school->currentTerm()?->id;
        $classes = DB::table('school_classes')->where('school_id', $user->school_id)->pluck('name', 'id');
        $subjects = DB::table('subjects')->where('school_id', $user->school_id)->pluck('name', 'id');
        $daily = TeacherAcademicScope::classIds($user)->map(fn ($classId) => (object) [
            'school_class_id' => (int) $classId,
            'class_name' => $classes[$classId] ?? null,
            'subject_id' => null,
            'subject_name' => 'Daily register',
            'attendance_type' => 'daily',
        ]);
        $assigned = TeacherAcademicScope::subjectAssignments($user, $termId)->map(fn ($assignment) => (object) [
            'school_class_id' => (int) $assignment->school_class_id,
            'class_name' => $classes[$assignment->school_class_id] ?? null,
            'subject_id' => (int) $assignment->subject_id,
            'subject_name' => $subjects[$assignment->subject_id] ?? null,
            'attendance_type' => 'subject',
            'streams' => DB::table('streams')->where('school_id', $user->school_id)->where('school_class_id', $assignment->school_class_id)->orderBy('name')->get(['id', 'name']),
        ]);

        return $this->ok($daily->concat($assigned)->filter(fn ($assignment) => $assignment->attendance_type === 'subject' || $user->hasPermission('attendance.daily'))->values());
    }

    private function slotQuery(Request $request, $student)
    {
        $user = $request->user();
        $query = DB::table('timetable_slots')->leftJoin('subjects', 'subjects.id', '=', 'timetable_slots.subject_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'timetable_slots.school_class_id')
            ->leftJoin('streams', 'streams.id', '=', 'timetable_slots.stream_id')
            ->where('timetable_slots.school_id', $user->school_id)
            ->when($user->school->currentTerm(), fn ($q, $term) => $q->where('timetable_slots.term_id', $term->id))
            ->select(['timetable_slots.id', 'timetable_slots.school_class_id', 'timetable_slots.subject_id', 'day_of_week', 'starts_at', 'ends_at', 'label', 'subjects.name as subject', 'school_classes.name as class_name', 'streams.name as stream_name']);
        if ($student) {
            $term = $user->school->currentTerm();
            $enrolmentClassId = $term ? \App\Models\StudentEnrolment::where('school_id', $user->school_id)
                ->where('student_id', $student->id)->where('term_id', $term->id)->value('school_class_id') : null;
            $classIds = collect([$enrolmentClassId, $student->school_class_id])->filter()->unique()->values();
            $query->whereIn('timetable_slots.school_class_id', $classIds)
                ->where(fn ($q) => $q->whereNull('timetable_slots.stream_id')->orWhere('timetable_slots.stream_id', $student->stream_id));
        } else {
            $assignments = TeacherAcademicScope::subjectAssignments($user, $user->school->currentTerm()?->id);
            $classIds = TeacherAcademicScope::classIds($user);
            $query->where(function ($scope) use ($user, $assignments, $classIds) {
                $scope->where(function ($assigned) use ($user) {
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

                if ($assignments->isNotEmpty() || $classIds->isNotEmpty()) {
                    $scope->orWhere(function ($unassigned) use ($assignments, $classIds) {
                        $unassigned->whereNull('timetable_slots.user_id')->where(function ($matches) use ($assignments, $classIds) {
                            foreach ($assignments as $assignment) {
                                $matches->orWhere(function ($pair) use ($assignment) {
                                    $pair->where('timetable_slots.school_class_id', $assignment->school_class_id)
                                        ->where('timetable_slots.subject_id', $assignment->subject_id);
                                });
                            }

                            if ($classIds->isNotEmpty()) {
                                $matches->orWhereIn('timetable_slots.school_class_id', $classIds);
                            }
                        });
                    });
                }
            });
        }

        return $query;
    }

    private function homeworkQuery(Request $request, $student)
    {
        $query = HomeworkAssignment::query()->where('school_id', $request->user()->school_id)->with(['subject:id,name', 'schoolClass:id,name']);
        if ($student) {
            $query->whereNotNull('published_at')->where('school_class_id', $student->school_class_id)
                ->where(fn ($q) => $q->whereNull('stream_id')->orWhere('stream_id', $student->stream_id));
        } else {
            $query->where('teacher_id', $request->user()->id);
        }
        if ($student && StudentSubjectSelectionService::classUsesIndividualSelection($student->schoolClass)) {
            $selected = $student->subjectSelections()->where('term_id', $request->user()->school->currentTerm()?->id)->pluck('subject_id');
            if ($selected->isNotEmpty()) {
                $query->whereIn('subject_id', $selected);
            }
        }

        return $query;
    }

    private function studentPayload($student): array
    {
        return ['id' => $student->id, 'name' => $student->name, 'admission_no' => $student->admission_no, 'photo_url' => $student->photoUrl(),
            'class' => $student->schoolClass?->name, 'stream' => $student->stream?->name];
    }
}
