<?php

namespace App\Services\Curriculum;

use App\Models\AuditLog;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\TransferEvidence;
use App\Models\Term;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TransferWorkflow
{
    public function record(Binding $binding, array $input): TransferEvidence
    {
        $user = Access::school($binding);
        abort_unless(Access::allows($user, 'manage'), 403);
        $data = Validator::make($input, ['origin_school' => 'required|string|max:255', 'academic_year' => 'required|integer|min:2000|max:2100',
            'school_record_reference' => 'required|string|min:5|max:5000', 'uneb_submission_reference' => 'nullable|string|min:5|max:5000'])->validate();
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        if ((int) $data['academic_year'] > (int) $term->year || ! $term->isOpen() || $term->isLocked()) {
            Engine::fail('Prior-school evidence requires an open report term and cannot refer to a future school year.');
        }
        $record = TransferEvidence::create($data + ['school_id' => $user->school_id, 'binding_id' => $binding->id, 'recorded_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.transfer.recorded', $record);

        return $record;
    }

    public function verify(TransferEvidence $record): void
    {
        $user = Access::school($record);
        abort_unless(Access::allows($user, 'manage'), 403);
        DB::transaction(function () use ($record, $user) {
            $record = TransferEvidence::lockForUpdate()->findOrFail($record->id);
            $binding = Binding::where('school_id', $user->school_id)->findOrFail($record->binding_id);
            $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
            if (! $term->isOpen() || $term->isLocked()) {
                Engine::fail('Open the report term before verifying prior-school evidence.');
            }
            if ($record->verified_at || (int) $record->recorded_by === (int) $user->id) {
                Engine::fail('An independent officer must verify the prior-school evidence.');
            }
            $record->update(['verified_by' => $user->id, 'verified_at' => now()]);
            AuditLog::record($user->school_id, 'curriculum.transfer.verified', $record);
        });
    }
}
