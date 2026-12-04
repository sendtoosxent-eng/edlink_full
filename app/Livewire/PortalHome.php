<?php

namespace App\Livewire;

use App\Support\NotificationVisibility;

use App\Models\AttendanceRecord;
use App\Models\Exam;
use App\Models\FeePayment;
use App\Models\SchoolEvent;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentConduct;
use App\Models\StudentEnrolment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PortalHome extends Component
{
    public string $selectedStudentId = '';

    public function mount(): void
    {
        $studentIds = $this->linkedStudentIds();
        $selectionKey = 'portal_student.'.Auth::id().'.'.Auth::user()->school_id;
        $requestedStudentId = request()->integer('student') ?: (int) session($selectionKey, 0);
        $this->selectedStudentId = (string) ($studentIds->contains($requestedStudentId)
            ? $requestedStudentId
            : ($studentIds->first() ?? ''));
        session([$selectionKey => $this->selectedStudentId]);
    }

    public function updatedSelectedStudentId($studentId): void
    {
        $studentId = (int) $studentId;

        if (! $this->linkedStudentIds()->contains($studentId)) {
            $this->selectedStudentId = (string) ($this->linkedStudentIds()->first() ?? '');
        }
    }

    public function selectStudent(string $studentId): void
    {
        $studentId = (int) $studentId;
        if ($this->linkedStudentIds()->contains($studentId)) {
            $this->selectedStudentId = (string) $studentId;
        }
    }

    protected function linkedStudentIds(): Collection
    {
        $user = Auth::user();
        $ids = $user->portalStudents()->where('students.school_id', $user->school_id)->pluck('students.id');

        if ($user->role === 'parent') {
            $ids = $ids->merge(
                Student::where('school_id', $user->school_id)
                    ->whereHas('guardians', fn ($query) => $query->where('email', $user->email))
                    ->pluck('id')
            );
        }

        return $ids->map(fn ($id) => (int) $id)->unique()->values();
    }

    public function render()
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['parent', 'student'], true), 403);

        $school = $user->school;
        $term = $school->currentTerm();
        $studentIds = $this->linkedStudentIds();
        $students = Student::with(['schoolClass', 'stream'])->where('school_id', $school->id)->whereIn('id', $studentIds)->orderBy('name')->get();

        if (! $studentIds->contains((int) $this->selectedStudentId)) {
            $this->selectedStudentId = (string) ($students->first()?->id ?? '');
        }

        $student = $students->firstWhere('id', (int) $this->selectedStudentId);
        $graduation = $student?->activeGraduation()->with('term')->first();
        if ($graduation) {
            $term = $graduation->term;
        }
        $studentAttendance = $student ? AttendanceRecord::where('school_id', $school->id)
            ->when($term, fn ($query) => $query->where('term_id', $term->id))
            ->where('student_id', $student->id)->latest('attendance_date')->get() : collect();

        $payments = $student ? FeePayment::posted()->where('school_id', $school->id)
            ->when($term, fn ($query) => $query->where('term_id', $term->id))
            ->where('student_id', $student->id)->latest('paid_at')->get() : collect();

        $termEnrolment = $student && $term ? StudentEnrolment::where(['school_id' => $school->id, 'student_id' => $student->id, 'term_id' => $term->id])->first() : null;
        $resultClassId = $termEnrolment?->school_class_id ?? $student?->school_class_id;
        $resultStreamId = $termEnrolment?->stream_id ?? $student?->stream_id;
        $exams = $student ? Exam::with('term')->where('school_id', $school->id)->whereNotNull('published_at')
            ->withResultsForStudent($student->id)
            ->when($term, fn ($query) => $query->where('term_id', $term->id))
            ->where('school_class_id', $resultClassId)
            ->where(fn ($query) => $query->whereNull('stream_id')->when($resultStreamId, fn ($stream) => $stream->orWhere('stream_id', $resultStreamId)))
            ->latest('published_at')->get() : collect();

        $feeRule = SchoolSetting::where(['school_id' => $school->id, 'key' => 'results_fee_clearance_required'])->value('value') === 'enabled';
        $events = SchoolEvent::where('school_id', $school->id)
            ->whereIn('target_audience', ['all', $user->role === 'parent' ? 'parents' : 'students'])
            ->whereDate('event_date', '>=', today())->orderBy('event_date')->take(5)->get();

        $notifications = NotificationVisibility::forUser($user)
            ->where('school_id', $school->id)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where(fn ($query) => $query->whereNull('student_id')->orWhere('student_id', $student?->id))
            ->latest()->limit(10)->get()
            ->map(fn ($notification) => [
                'type' => $notification->category === 'general' ? 'announcement' : $notification->category,
                'message' => $notification->title.': '.$notification->message,
            ]);
        if ($student) {
            if ($user->role === 'parent' && $term && $student->balance($term) > 0) {
                $notifications->push(['type' => 'fees', 'message' => $student->name.' has an outstanding balance of '.number_format($student->balance($term), 0).'.']);
            }
            $latestAttendance = $studentAttendance->first();
            if ($latestAttendance && in_array($latestAttendance->status, ['absent', 'late'], true)) {
                $notifications->push(['type' => 'attendance', 'message' => $student->name.' was marked '.ucfirst($latestAttendance->status).' on '.$latestAttendance->attendance_date->format('d M Y').'.']);
            }
        }
        foreach ($exams as $exam) {
            $notifications->push(['type' => 'results', 'message' => $exam->name.' results have been published.']);
        }
        foreach ($events as $event) {
            $notifications->push(['type' => 'event', 'message' => $event->title.' — '.$event->event_date->format('d M Y').'.']);
        }

        $week = collect(range(6, 0))->map(fn ($offset) => now()->subDays($offset)->startOfDay());
        $attendanceSeries = $week->map(fn ($day) => $studentAttendance->filter(fn ($record) => $record->attendance_date->isSameDay($day))->whereIn('status', ['present', 'late'])->count())->values();
        $absenceSeries = $week->map(fn ($day) => $studentAttendance->filter(fn ($record) => $record->attendance_date->isSameDay($day))->where('status', 'absent')->count())->values();

        $performance = $student && $term ? DB::table('exam_marks')
            ->join('exam_papers', 'exam_papers.id', '=', 'exam_marks.exam_paper_id')
            ->join('exams', 'exams.id', '=', 'exam_papers.exam_id')
            ->join('exam_paper_submissions', 'exam_paper_submissions.exam_paper_id', '=', 'exam_papers.id')
            ->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')
            ->where('exam_marks.student_id', $student->id)->where('exams.school_id', $school->id)->where('exams.term_id', $term->id)
            ->where('exam_paper_submissions.status', 'approved')
            ->select('subjects.name', DB::raw('round(avg(exam_marks.score / exam_papers.maximum_score * 100), 1) as average'))
            ->groupBy('subjects.id', 'subjects.name')->orderBy('subjects.name')->get() : collect();

        $timetable = collect();
        if ($student && $term) {
            $loadTimetable = function (int $classId) use ($school, $term, $resultStreamId) {
                return DB::table('timetable_slots')->leftJoin('subjects', 'subjects.id', '=', 'timetable_slots.subject_id')
                    ->where('timetable_slots.school_id', $school->id)->where('timetable_slots.term_id', $term->id)
                    ->where('timetable_slots.school_class_id', $classId)
                    ->where(function ($query) use ($resultStreamId) {
                        $query->whereNull('timetable_slots.stream_id')
                            ->when($resultStreamId, fn ($stream) => $stream->orWhere('timetable_slots.stream_id', $resultStreamId));
                    })
                    ->where('timetable_slots.day_of_week', now()->format('l'))
                    ->orderBy('timetable_slots.starts_at')
                    ->get(['starts_at', 'ends_at', 'label', 'subjects.name as subject']);
            };

            // Prefer the term enrolment, but recover gracefully when legacy data
            // has not been backfilled and the learner record still has the class.
            $timetable = $resultClassId ? $loadTimetable((int) $resultClassId) : collect();
            if ($timetable->isEmpty() && $student->school_class_id && (int) $student->school_class_id !== (int) $resultClassId) {
                $timetable = $loadTimetable((int) $student->school_class_id);
            }
        }

        $fees = [
            'expected' => $student && $term ? $student->totalDue($term) : 0,
            'paid' => $student && $term ? $student->totalPaid($term) : 0,
            'balance' => $student && $term ? max(0, $student->balance($term)) : 0,
        ];
        $isParent = $user->role === 'parent';
        $conducts = $isParent && $student ? StudentConduct::with('recordedBy')
            ->where('school_id', $school->id)->where('student_id', $student->id)->latest('occurred_on')->latest('id')->get() : collect();

        return view('livewire.student-dashboard', compact(
            'school', 'term', 'students', 'student', 'studentAttendance', 'attendanceSeries', 'absenceSeries',
            'performance', 'timetable', 'events', 'exams', 'feeRule', 'notifications', 'payments', 'fees', 'isParent', 'graduation', 'conducts'
        ), ['pageTitle' => $isParent ? 'Parent Dashboard' : 'Student Dashboard']);
    }
}
