<?php

namespace App\Services\Curriculum;

use App\Models\AuditLog;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\ChecklistRecord;
use App\Models\Curriculum\Profile;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Term;
use App\Support\TeacherAcademicScope;
use Illuminate\Support\Facades\DB;

class Checklists
{
    public static function templates(): array
    {
        return config('curriculum-checklists', []);
    }

    public static function count(array $template, array $observations): array
    {
        $keys = array_column($template['indicators'], 'key');
        if (array_diff(array_keys($observations), $keys) || array_diff($keys, array_keys($observations))) {
            Engine::fail('Record each official checklist indicator as observed, not observed, or not assessed.');
        }
        $groups = [];
        foreach ($template['indicators'] as $indicator) {
            $value = $observations[$indicator['key']];
            if (! in_array($value, [true, false, null], true)) {
                Engine::fail('Checklist values must be true, false or null (not assessed).');
            }
            $group = $indicator['group'];
            $groups[$group] ??= ['observed' => 0, 'not_observed' => 0, 'not_assessed' => 0];
            $groups[$group][$value === null ? 'not_assessed' : ($value ? 'observed' : 'not_observed')]++;
        }

        return $groups;
    }

    public function record(Binding $binding, ?int $subjectId, string $templateKey, array $observations, string $reference): ChecklistRecord
    {
        $user = Access::school($binding);
        abort_unless(Access::allows($user, 'assess'), 403);
        $template = self::templates()[$templateKey] ?? null;
        if (! $template || ($template['review_status'] ?? '') !== 'verified') {
            Engine::fail('Choose a reviewed official checklist template.');
        }
        $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
        $class = SchoolClass::where('school_id', $user->school_id)->findOrFail($binding->school_class_id);
        $profile = Profile::where('school_id', $user->school_id)->findOrFail($binding->profile_id);
        if ($profile->framework !== 'uce_cbc' || ! $term->isOpen() || $term->isLocked()
            || (int) $class->sort_order !== (int) $template['senior'] || ! in_array((int) $term->term_number, $template['terms'], true)
            || (int) $profile->academic_year !== (int) $template['academic_year']) {
            Engine::fail('Checklist does not apply to this curriculum, school year, senior level or term.');
        }
        if ($template['type'] === 'subject') {
            $subject = Subject::where('school_id', $user->school_id)->findOrFail($subjectId);
            if (! in_array(strtolower(trim($subject->name)), $template['subject_names'], true)) {
                Engine::fail('Checklist must match the subject named in the official document.');
            }
        } elseif ($subjectId !== null) {
            Engine::fail('Integrated-project checklists are separate from subject marks.');
        }
        if (TeacherAcademicScope::isTeacher($user) && ! Access::allows($user, 'manage')) {
            abort_unless($subjectId ? TeacherAcademicScope::canEnterPaper($user, $class->id, $subjectId, $term->id) : TeacherAcademicScope::classIds($user)->contains($class->id), 403);
        }
        if (mb_strlen(trim($reference)) < 5 || mb_strlen($reference) > 5000) {
            Engine::fail('Record an evidence or portfolio reference for the checklist.');
        }
        $counts = self::count($template, $observations);
        $record = ChecklistRecord::create(['school_id' => $user->school_id, 'binding_id' => $binding->id, 'subject_id' => $subjectId,
            'template_key' => $templateKey, 'template_snapshot' => $template, 'observations' => $observations, 'counts' => $counts,
            'evidence_reference' => $reference, 'recorded_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.checklist.recorded', $record);

        return $record;
    }

    public function approve(ChecklistRecord $record): void
    {
        $user = Access::school($record);
        abort_unless(Access::allows($user, 'approve'), 403);
        DB::transaction(function () use ($record, $user) {
            $record = ChecklistRecord::lockForUpdate()->findOrFail($record->id);
            $binding = Binding::where('school_id', $user->school_id)->findOrFail($record->binding_id);
            if (TeacherAcademicScope::isTeacher($user) && ! Access::allows($user, 'manage')) {
                abort_unless($record->subject_id ? TeacherAcademicScope::canEnterPaper($user, $binding->school_class_id, $record->subject_id, $binding->term_id) : TeacherAcademicScope::classIds($user)->contains($binding->school_class_id), 403);
            }
            $term = Term::where('school_id', $user->school_id)->findOrFail($binding->term_id);
            if ($record->status !== 'draft' || (int) $record->recorded_by === (int) $user->id || ! $term->isOpen() || $term->isLocked()) {
                Engine::fail('A different reviewer must approve a draft checklist in an open term.');
            }
            self::count($record->template_snapshot, $record->observations);
            $record->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
            AuditLog::record($user->school_id, 'curriculum.checklist.approved', $record);
        });
    }
}
