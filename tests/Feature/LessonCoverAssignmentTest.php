<?php

use App\Livewire\NotificationCenter;
use App\Models\LessonAbsenceReport;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('assigns one lesson period to a replacement teacher and exposes it on mobile', function () {
    $this->travelTo(now()->startOfDay()->addHours(8));
    $school = School::create(['name' => 'Cover School', 'slug' => 'cover-school', 'license_status' => 'active']);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin', 'employment_status' => 'active']);
    $absent = User::factory()->create(['school_id' => $school->id, 'role' => 'teacher', 'employment_status' => 'active']);
    $replacement = User::factory()->create(['school_id' => $school->id, 'role' => 'teacher', 'employment_status' => 'active']);
    $term = Term::create(['school_id' => $school->id, 'name' => 'Term 1', 'year' => now()->year, 'is_current' => true, 'status' => 'open']);
    $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'S3']);
    $subject = Subject::create(['school_id' => $school->id, 'name' => 'Physics', 'code' => 'PHY']);
    $slotId = DB::table('timetable_slots')->insertGetId([
        'school_id' => $school->id, 'term_id' => $term->id, 'school_class_id' => $class->id,
        'subject_id' => $subject->id, 'user_id' => $absent->id, 'day_of_week' => now()->format('l'),
        'starts_at' => '09:00:00', 'ends_at' => '10:00:00', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $report = LessonAbsenceReport::create([
        'school_id' => $school->id, 'user_id' => $absent->id, 'timetable_slot_id' => $slotId,
        'lesson_date' => today(), 'lesson_details' => ['subject' => 'Physics'],
    ]);
    $notificationId = DB::table('school_notifications')->insertGetId([
        'school_id' => $school->id, 'user_id' => $admin->id, 'title' => 'Teacher lesson absence reported',
        'message' => 'Cover needed', 'type' => 'warning', 'category' => 'lesson_absence',
        'event_key' => 'lesson-absence:'.$report->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    Livewire::actingAs($admin)->test(NotificationCenter::class)
        ->call('openLessonCoverModal', $notificationId)
        ->set('replacementTeacherId', (string) $replacement->id)
        ->call('assignLessonCover')
        ->assertSet('showLessonCoverModal', false);

    $this->assertDatabaseHas('lesson_cover_assignments', [
        'lesson_absence_report_id' => $report->id, 'timetable_slot_id' => $slotId,
        'original_teacher_id' => $absent->id, 'replacement_teacher_id' => $replacement->id,
        'assigned_by' => $admin->id, 'status' => 'active',
    ]);
    Sanctum::actingAs($replacement, ['mobile']);
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.today_timetable.0.id', $slotId)
        ->assertJsonPath('data.today_timetable.0.subject', 'Physics');
    $this->travelBack();
});
