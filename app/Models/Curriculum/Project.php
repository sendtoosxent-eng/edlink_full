<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $table = 'curriculum_projects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['student_ids' => 'array', 'milestones' => 'array'];
    }
}
