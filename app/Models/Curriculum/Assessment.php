<?php

namespace App\Models\Curriculum;

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class Assessment extends Model
{
    protected $table = 'curriculum_assessments';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $assessment) {
            if ($assessment->isDirty(['school_id', 'profile_id', 'term_id', 'school_class_id', 'subject_id', 'project_id', 'kind', 'outcome_ids', 'rubric', 'questions', 'policy_snapshot', 'roster'])) {
                Engine::fail('Assessment structure and policy snapshots are immutable. Create a new draft version.');
            }
        });
    }

    protected function casts(): array
    {
        return ['outcome_ids' => 'array', 'rubric' => 'array', 'questions' => 'array', 'policy_snapshot' => 'array', 'roster' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'published_at' => 'datetime'];
    }

    public function profile()
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function scores()
    {
        return $this->hasMany(Score::class, 'assessment_id');
    }
}
