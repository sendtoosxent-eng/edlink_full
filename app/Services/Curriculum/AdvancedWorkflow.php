<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Combination;
use App\Models\Curriculum\CombinationChoice;
use App\Models\Curriculum\Construct;
use App\Models\Curriculum\Profile;
use App\Models\StudentSubjectSelection;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AdvancedWorkflow
{
    public function construct(Profile $profile, array $input): Construct
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        if ($profile->framework !== 'uace_aligned') {
            Engine::fail('Constructs belong to the aligned A-Level framework.');
        }
        $data = Validator::make($input, ['subject_id' => 'required|integer', 'code' => 'required|string|max:50', 'title' => 'required|string|max:255', 'paper_number' => 'required|integer|min:1|max:10', 'bands' => 'required|array', 'source_url' => 'required|url:https|max:1000'])->validate();
        Subject::where('school_id', $user->school_id)->findOrFail($data['subject_id']);
        $data['bands'] = AdvancedEngine::bands($data['bands']);

        return Construct::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id]);
    }

    public function combination(Profile $profile, array $input): Combination
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        if ($profile->framework !== 'uace_aligned') {
            Engine::fail('Select an aligned A-Level curriculum version.');
        }
        $data = Validator::make($input, ['name' => 'required|string|max:255', 'principal_ids' => 'required|array|size:3', 'principal_ids.*' => 'required|integer|distinct', 'subsidiary_ids' => 'required|array|min:1|max:3', 'subsidiary_ids.*' => 'required|integer|distinct', 'source_url' => 'required|url:https|max:1000'])->validate();
        $all = array_merge($data['principal_ids'], $data['subsidiary_ids']);
        if (count(array_unique($all)) !== count($all) || Subject::where('school_id', $user->school_id)->whereIn('id', $all)->count() !== count($all)) {
            Engine::fail('Choose distinct principal/subsidiary subjects from this school.');
        }
        $data['principal_ids'] = array_map('intval', $data['principal_ids']);
        $data['subsidiary_ids'] = array_map('intval', $data['subsidiary_ids']);

        return Combination::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id]);
    }

    public function choose(Combination $combination, int $bindingId): void
    {
        $user = Access::school($combination);
        abort_unless(Access::allows($user, 'manage'), 403);
        $binding = Binding::where('school_id', $user->school_id)->findOrFail($bindingId);
        if ((int) $binding->profile_id !== (int) $combination->profile_id) {
            Engine::fail('Combination and learner binding must use the same A-Level version.');
        }
        DB::transaction(function () use ($combination, $binding, $user) {
            $existing = CombinationChoice::where('binding_id', $binding->id)->first();
            if ($existing && (int) $existing->combination_id !== (int) $combination->id) {
                Engine::fail('A combination is already assigned. Preserve historical subject choices; use a new term binding for a change.');
            }
            if (Assessment::where('school_id', $user->school_id)->where('term_id', $binding->term_id)->whereJsonContains('roster', (int) $binding->student_id)->exists()) {
                Engine::fail('Assign subject combinations before creating an assessment roster.');
            }
            CombinationChoice::firstOrCreate(['binding_id' => $binding->id], ['school_id' => $user->school_id, 'combination_id' => $combination->id, 'selected_by' => $user->id]);
            $selections = StudentSubjectSelection::where(['school_id' => $user->school_id, 'student_id' => $binding->student_id, 'term_id' => $binding->term_id])->get();
            if ($selections->isNotEmpty()) {
                $expected = collect($combination->principal_ids)->map(fn ($id) => $id.':principal')
                    ->merge(collect($combination->subsidiary_ids)->map(fn ($id) => $id.':subsidiary'))->sort()->values()->all();
                $actual = $selections->map(fn ($row) => $row->subject_id.':'.$row->selection_type)->sort()->values()->all();
                if ($actual !== $expected) {
                    Engine::fail('Existing learner subject selections are preserved. Use a new term binding for a different combination.');
                }

                return;
            }
            foreach (['principal' => $combination->principal_ids, 'subsidiary' => $combination->subsidiary_ids] as $type => $ids) {
                foreach ($ids as $id) {
                    StudentSubjectSelection::create(['school_id' => $user->school_id, 'student_id' => $binding->student_id, 'term_id' => $binding->term_id, 'subject_id' => $id, 'selection_type' => $type, 'selected_by' => $user->id]);
                }
            }
        });
    }
}
