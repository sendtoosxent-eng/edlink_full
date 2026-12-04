<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class MarkRevision extends Model
{
    protected $table = 'curriculum_mark_revisions';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => Engine::fail('Calculation and revision histories are append-only.'));
    }

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
