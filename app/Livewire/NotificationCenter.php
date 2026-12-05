<?php

namespace App\Livewire;

use App\Support\NotificationVisibility;

use App\Models\LessonAbsenceReport;
use App\Models\User;
use App\Support\TeacherAcademicScope;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class NotificationCenter extends Component
{
    public bool $showLessonCoverModal = false;
    public ?int $coverReportId = null;
    public string $replacementTeacherId = '';
    public array $coverLesson = [];
    public array $replacementTeachers = [];

    public function markRead(int $notificationId): void
    {
        if (! Schema::hasTable('school_notification_reads')) {
            return;
        }

        $user = Auth::user();
        $allowed = NotificationVisibility::forUser($user)
            ->where('id', $notificationId)
            ->where('school_id', $user->school_id)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->exists();

        abort_unless($allowed, 404);

        DB::table('school_notification_reads')->updateOrInsert(
            ['school_notification_id' => $notificationId, 'user_id' => $user->id],
            ['read_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function markAllRead(): void
    {
        if (! Schema::hasTable('school_notification_reads')) {
            return;
        }

        $user = Auth::user();
        $ids = NotificationVisibility::forUser($user)
            ->where('school_id', $user->school_id)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->pluck('id');

        foreach ($ids as $id) {
            DB::table('school_notification_reads')->updateOrInsert(
                ['school_notification_id' => $id, 'user_id' => $user->id],
                ['read_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function openLessonCoverModal(int $notificationId): void
    {
        $user = Auth::user();
        $notification = NotificationVisibility::forUser($user, 'notifications')
            ->where('notifications.id', $notificationId)->where('notifications.category', 'lesson_absence')->first(['notifications.event_key']);
        abort_unless($notification && str_starts_with((string) $notification->event_key, 'lesson-absence:'), 404);

        $reportId = (int) Str::after((string) $notification->event_key, 'lesson-absence:');
        $report = LessonAbsenceReport::where('school_id', $user->school_id)->whereKey($reportId)->firstOrFail();
        $slot = DB::table('timetable_slots')->leftJoin('subjects', 'subjects.id', '=', 'timetable_slots.subject_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'timetable_slots.school_class_id')
            ->leftJoin('streams', 'streams.id', '=', 'timetable_slots.stream_id')
            ->leftJoin('users as original_teacher', 'original_teacher.id', '=', 'timetable_slots.user_id')
            ->where('timetable_slots.id', $report->timetable_slot_id)->where('timetable_slots.school_id', $user->school_id)
            ->first(['timetable_slots.*', 'subjects.name as subject', 'school_classes.name as class_name', 'school_classes.class_teacher_user_id', 'streams.name as stream_name', 'original_teacher.name as original_teacher_name']);
        abort_unless($slot && $this->canManageLessonCover($user, $slot), 403);
        $originalTeacherName = $slot->original_teacher_name ?: User::whereKey($report->user_id)->value('name');

        $this->coverReportId = $report->id;
        $this->replacementTeacherId = '';
        $this->coverLesson = [
            'subject' => $slot->subject ?: ($slot->label ?: 'Lesson'), 'class_name' => $slot->class_name ?: 'Class',
            'stream_name' => $slot->stream_name, 'date' => $report->lesson_date->format('d M Y'),
            'starts_at' => substr($slot->starts_at, 0, 5), 'ends_at' => substr($slot->ends_at, 0, 5),
            'original_teacher_name' => $originalTeacherName,
        ];
        $this->replacementTeachers = User::where('school_id', $user->school_id)->where('role', 'teacher')->where('employment_status', 'active')
            ->whereKeyNot($report->user_id)->orderBy('name')->get()->reject(fn (User $teacher) => $teacher->isOnLeave())->map(fn (User $teacher) => ['id' => $teacher->id, 'name' => $teacher->name, 'job_title' => $teacher->job_title])->values()->all();
        $this->showLessonCoverModal = true;
    }

    public function closeLessonCoverModal(): void
    {
        $this->reset(['showLessonCoverModal', 'coverReportId', 'replacementTeacherId', 'coverLesson', 'replacementTeachers']);
    }

    public function assignLessonCover(): void
    {
        $user = Auth::user();
        $this->validate(['replacementTeacherId' => ['required', 'integer']]);
        $report = LessonAbsenceReport::where('school_id', $user->school_id)->whereKey($this->coverReportId)->firstOrFail();
        $slot = DB::table('timetable_slots')->leftJoin('subjects', 'subjects.id', '=', 'timetable_slots.subject_id')->join('school_classes', 'school_classes.id', '=', 'timetable_slots.school_class_id')
            ->where('timetable_slots.id', $report->timetable_slot_id)->where('timetable_slots.school_id', $user->school_id)->first(['timetable_slots.*', 'subjects.name as subject', 'school_classes.class_teacher_user_id']);
        abort_unless($slot && $this->canManageLessonCover($user, $slot), 403);
        $replacement = User::where('school_id', $user->school_id)->where('role', 'teacher')->where('employment_status', 'active')->findOrFail((int) $this->replacementTeacherId);
        if ($replacement->id === (int) $report->user_id || $replacement->isOnLeave()) {
            throw ValidationException::withMessages(['replacementTeacherId' => 'Choose an available teacher other than the absent teacher.']);
        }

        $alreadyAssigned = DB::table('lesson_cover_assignments')->where('school_id', $user->school_id)->where('timetable_slot_id', $slot->id)->whereDate('lesson_date', $report->lesson_date)->where('status', 'active')->exists();
        if ($alreadyAssigned) {
            throw ValidationException::withMessages(['replacementTeacherId' => 'This lesson already has a temporary replacement.']);
        }
        $conflict = DB::table('timetable_slots')->where('school_id', $user->school_id)->where('user_id', $replacement->id)->where('day_of_week', $slot->day_of_week)
            ->where('starts_at', '<', $slot->ends_at)->where('ends_at', '>', $slot->starts_at)->exists()
            || DB::table('lesson_cover_assignments')->where('school_id', $user->school_id)->where('replacement_teacher_id', $replacement->id)->where('lesson_date', $report->lesson_date)->where('status', 'active')
                ->where('starts_at', '<', $slot->ends_at)->where('ends_at', '>', $slot->starts_at)->exists();
        if ($conflict) {
            throw ValidationException::withMessages(['replacementTeacherId' => 'That teacher already has another lesson during this period.']);
        }

        DB::transaction(function () use ($user, $report, $slot, $replacement): void {
            DB::table('lesson_cover_assignments')->insert([
                'school_id' => $user->school_id, 'lesson_absence_report_id' => $report->id, 'timetable_slot_id' => $slot->id,
                'original_teacher_id' => $report->user_id, 'replacement_teacher_id' => $replacement->id, 'assigned_by' => $user->id,
                'lesson_date' => $report->lesson_date, 'starts_at' => $slot->starts_at, 'ends_at' => $slot->ends_at,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('school_notifications')->insert([
                'school_id' => $user->school_id, 'user_id' => $replacement->id, 'title' => 'Temporary lesson cover assigned',
                'message' => 'You are covering '.($slot->subject ?: ($slot->label ?: 'a lesson')).' for '.$report->lesson_date->format('d M Y').' from '.substr($slot->starts_at, 0, 5).' to '.substr($slot->ends_at, 0, 5).'.',
                'type' => 'info', 'category' => 'lesson_cover', 'event_key' => 'lesson-cover:'.$report->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        session()->flash('status', 'Temporary lesson cover assigned. It will end automatically after this period.');
        $this->closeLessonCoverModal();
    }

    private function canManageLessonCover(User $user, object $slot): bool
    {
        return in_array($user->role, ['admin', 'superadmin', 'academic_admin'], true)
            || (int) $slot->class_teacher_user_id === (int) $user->id;
    }

    public function render()
    {
        $user = Auth::user();
        $query = NotificationVisibility::forUser($user, 'notifications')
            ->where('notifications.school_id', $user->school_id)
            ->where(fn ($query) => $query->whereNull('notifications.user_id')->orWhere('notifications.user_id', $user->id))
            ->latest('notifications.created_at');

        if (Schema::hasTable('school_notification_reads')) {
            $query->leftJoin('school_notification_reads as reads', function ($join) use ($user): void {
                $join->on('reads.school_notification_id', '=', 'notifications.id')
                    ->where('reads.user_id', $user->id);
            });
        }

        $notifications = $query->get([
            'notifications.id', 'notifications.title', 'notifications.message',
            'notifications.type', 'notifications.category', 'notifications.event_key', 'notifications.created_at',
            Schema::hasTable('school_notification_reads') ? 'reads.read_at' : 'notifications.read_at',
        ]);

        return view('livewire.notification-center', [
            'notifications' => $notifications,
            'unreadCount' => $notifications->whereNull('read_at')->count(),
        ])->title('Notification Center');
    }
}
