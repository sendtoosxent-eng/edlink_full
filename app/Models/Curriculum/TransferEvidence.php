<?php

namespace App\Models\Curriculum;

use App\Services\Curriculum\Engine;
use Illuminate\Database\Eloquent\Model;

class TransferEvidence extends Model
{
    protected $table = 'curriculum_transfer_evidence';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $record) {
            if ($record->isDirty(['school_id', 'binding_id', 'origin_school', 'academic_year', 'school_record_reference', 'uneb_submission_reference', 'recorded_by'])) {
                Engine::fail('Evidence snapshots are immutable. Create a new reviewed record to retain the history.');
            }
        });
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
