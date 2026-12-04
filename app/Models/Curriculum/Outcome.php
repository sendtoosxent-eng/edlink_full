<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class Outcome extends Model
{
    protected $table = 'curriculum_outcomes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['skills' => 'array'];
    }
}
