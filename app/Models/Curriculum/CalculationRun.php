<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class CalculationRun extends Model
{
    protected $table = 'curriculum_calculation_runs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => Engine::fail('Calculation and revision histories are append-only.'));
    }

    protected function casts(): array
    {
        return ['calculation' => 'array'];
    }
}
