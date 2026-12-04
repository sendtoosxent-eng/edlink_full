<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class Score extends Model
{
    protected $table = 'curriculum_scores';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $score) {
            if ($score->getRawOriginal('snapshot') !== null && $score->isDirty()) {
                Engine::fail('Published marks are immutable. Create a new assessment version to record a correction.');
            }
        });
        static::deleting(function (self $score) {
            if ($score->getRawOriginal('snapshot') !== null) {
                Engine::fail('Published marks must be retained with their assessment history.');
            }
        });
    }

    protected function casts(): array
    {
        return ['scores' => 'array', 'snapshot' => 'array', 'outcome_scores' => 'array', 'selected_questions' => 'array'];
    }
}
