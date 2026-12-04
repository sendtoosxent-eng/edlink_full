<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class OfficialResult extends Model
{
    protected $table = 'curriculum_official_results';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['school_id', 'profile_id', 'student_id', 'subject_id', 'component', 'exam_year', 'candidate_number', 'grade', 'reference', 'recorded_by'])) {
                Engine::fail('Published source and result definitions are retained. Create a new reviewed version or amendment.');
            }
        });
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
