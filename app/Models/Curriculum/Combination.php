<?php

namespace App\Models\Curriculum;

use Illuminate\Database\Eloquent\Model;

class Combination extends Model
{
    protected $table = 'curriculum_combinations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['principal_ids' => 'array', 'subsidiary_ids' => 'array'];
    }
}
