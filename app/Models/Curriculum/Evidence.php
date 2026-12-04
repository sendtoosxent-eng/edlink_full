<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class Evidence extends Model
{
    protected $table = 'curriculum_evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
