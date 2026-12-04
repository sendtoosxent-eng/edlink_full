<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class Construct extends Model
{
    protected $table = 'curriculum_constructs';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['school_id', 'profile_id', 'subject_id', 'code', 'title', 'paper_number', 'bands', 'source_url'])) {
                Engine::fail('Published source and result definitions are retained. Create a new reviewed version or amendment.');
            }
        });
    }

    protected function casts(): array
    {
        return ['bands' => 'array'];
    }
}
