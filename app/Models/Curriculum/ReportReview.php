<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class ReportReview extends Model
{
    protected $table = 'curriculum_report_reviews';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['school_id', 'binding_id', 'context', 'content', 'recorded_by'])) {
                Engine::fail('Evidence snapshots are immutable. Create a new reviewed record to retain the history.');
            }
        });
    }

    protected function casts(): array
    {
        return ['content' => 'array', 'published_at' => 'datetime'];
    }
}
