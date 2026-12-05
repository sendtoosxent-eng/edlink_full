<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LessonCoverAssignment extends Model
{
    protected $fillable = [
        'school_id', 'lesson_absence_report_id', 'timetable_slot_id',
        'original_teacher_id', 'replacement_teacher_id', 'assigned_by',
        'lesson_date', 'starts_at', 'ends_at', 'status',
    ];

    protected $casts = ['lesson_date' => 'date'];
}
