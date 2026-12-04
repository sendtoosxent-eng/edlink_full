<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class ChecklistRecord extends Model
{
    protected $table = 'curriculum_checklist_records';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['school_id', 'binding_id', 'subject_id', 'template_key', 'template_snapshot', 'observations', 'counts', 'evidence_reference', 'recorded_by'])) {
                Engine::fail('Evidence snapshots are immutable. Create a new reviewed record to retain the history.');
            }
        });
    }

    protected function casts(): array
    {
        return ['template_snapshot' => 'array', 'observations' => 'array', 'counts' => 'array', 'approved_at' => 'datetime'];
    }
}
