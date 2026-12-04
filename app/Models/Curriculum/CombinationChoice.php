<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class CombinationChoice extends Model
{
    protected $table = 'curriculum_combination_choices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }
}
