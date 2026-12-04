<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $table = 'curriculum_profiles';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $profile) {
            if ($profile->isDirty(['policy', 'framework', 'academic_year', 'cohort', 'stage', 'source_url'])) {
                Engine::fail('Curriculum policy versions are immutable. Create a new version and bind a future term.');
            }
        });
    }

    protected function casts(): array
    {
        return ['policy' => 'array'];
    }
}
