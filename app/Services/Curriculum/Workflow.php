<?php

namespace App\Services\Curriculum;

use App\Models\AuditLog;
use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Binding;
use App\Models\Curriculum\Construct;
use App\Models\Curriculum\Evidence;
use App\Models\Curriculum\MarkRevision;
use App\Models\Curriculum\OfficialResult;
use App\Models\Curriculum\Outcome;
use App\Models\Curriculum\Profile;
use App\Models\Curriculum\Project;
use App\Models\Curriculum\Score;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Services\StudentSubjectSelectionService;
use App\Support\TeacherAcademicScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class Workflow
{
    public function profile(array $input): Profile
    {
        $user = Access::requireRight('manage');
        $data = Validator::make($input, ['name' => 'required|string|max:255', 'framework' => 'required|in:uce_cbc,uace_aligned,legacy_olevel,legacy_alevel',
            'academic_year' => 'required|integer|min:2000|max:2100', 'cohort' => 'required|string|max:100', 'source_url' => 'required|url:https|max:1000', 'policy' => 'present|array'])->validate();
        $data['policy'] = Engine::policy($data['policy'], $data['framework']);
        $profile = Profile::create($data + ['school_id' => $user->school_id, 'stage' => config('secondary-curriculum.frameworks.'.$data['framework'].'.stage'), 'created_by' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.profile.created', $profile);

        return $profile;
    }

    public function bind(Profile $profile, int $termId, int $classId): int
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        $term = Term::where('school_id', $user->school_id)->findOrFail($termId);
        $class = SchoolClass::where('school_id', $user->school_id)->findOrFail($classId);
        if (! $term->isOpen() || $term->isLocked() || (int) $term->year !== (int) $profile->academic_year || $class->education_stage !== $profile->stage) {
            Engine::fail('Select an open, unlocked term in the profile year and a class in the same level.');
        }
        $students = $this->classStudents($class, $termId)->get();
        if ($students->isEmpty()) {
            Engine::fail('No active learners are enrolled in this class.');
        }

        return DB::transaction(function () use ($profile, $term, $class, $students, $user) {
            foreach ($students as $student) {
                $existing = Binding::where('school_id', $user->school_id)->where('student_id', $student->id)->where('term_id', $term->id)->lockForUpdate()->first();
                if ($existing && $existing->profile_id !== $profile->id) {
                    Engine::fail('This cohort already has a curriculum in this term. Create a new term/profile; existing bindings are preserved.');
                }
                Binding::firstOrCreate(['school_id' => $user->school_id, 'student_id' => $student->id, 'term_id' => $term->id], ['school_class_id' => $class->id, 'profile_id' => $profile->id]);
            }
            AuditLog::record($user->school_id, 'curriculum.cohort.bound', $profile, ['class_id' => $class->id, 'term_id' => $term->id, 'learners' => $students->count()]);

            return $students->count();
        });
    }

    public function outcome(Profile $profile, array $input): Outcome
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        $data = Validator::make($input, ['subject_id' => 'required|integer', 'senior' => 'required|integer|min:1|max:6', 'term_number' => 'required|integer|min:1|max:3',
            'code' => 'required|string|max:80', 'topic' => 'required|string|max:255', 'outcome' => 'required|string|max:5000', 'competency' => 'required|string|max:5000', 'skills' => 'nullable|array', 'skills.*' => 'string|max:100', 'source_url' => 'required|url:https|max:1000'])->validate();
        Subject::where('school_id', $user->school_id)->findOrFail($data['subject_id']);
        if (! in_array((int) $data['senior'], config('secondary-curriculum.frameworks.'.$profile->framework.'.seniors'), true)) {
            Engine::fail('Learning outcome belongs to the wrong secondary level.');
        }

        return Outcome::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id]);
    }

    public function importOutcomes(Profile $profile, string $csv): int
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, 0, ',', '"', '');
        $required = ['subject_id', 'senior', 'term_number', 'code', 'topic', 'outcome', 'competency', 'source_url'];
        if ($header !== $required) {
            Engine::fail('CSV header must be: '.implode(',', $required));
        }
        try {
            return DB::transaction(function () use ($profile, $stream, $header) {
                $count = 0;
                while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    if ($row === [null]) {
                        continue;
                    }
                    if (count($row) !== count($header) || ++$count > 2000) {
                        Engine::fail('Import at most 2,000 complete outcome rows.');
                    }
                    $this->outcome($profile, array_combine($header, $row));
                }

                return $count;
            });
        } finally {
            fclose($stream);
        }
    }

    public function assessment(Profile $profile, array $input): Assessment
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'assess'), 403);
        $data = Validator::make($input, ['term_id' => 'required|integer', 'school_class_id' => 'required|integer', 'subject_id' => 'nullable|integer',
            'title' => 'required|string|max:255', 'kind' => 'required|string', 'instructions' => 'nullable|string|max:20000',
            'outcome_ids' => 'required|array|min:1', 'outcome_ids.*' => 'integer', 'rubric' => 'required|array', 'questions' => 'array|max:100', 'questions.*.scenario' => 'required|string|max:20000', 'questions.*.prompt' => 'required|string|max:20000', 'questions.*.outcome_ids' => 'required|array', 'questions.*.criterion_keys' => 'required|array', 'questions.*.section' => 'nullable|string|max:20', 'paper_template' => 'nullable|string|max:100',
            'project_id' => 'nullable|integer', 'project_phase' => 'nullable|in:planning,implementation,reporting,dissemination',
            'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date|after:starts_at', 'venue' => 'nullable|string|max:255'])->validate();
        $term = Term::where('school_id', $user->school_id)->findOrFail($data['term_id']);
        $class = SchoolClass::where('school_id', $user->school_id)->findOrFail($data['school_class_id']);
        if (! $term->isOpen() || $term->isLocked() || (int) $term->year !== (int) $profile->academic_year || $class->education_stage !== $profile->stage) {
            Engine::fail('Assessment term and class must match the profile year and level and remain open.');
        }
        if (! in_array($data['kind'], config('secondary-curriculum.frameworks.'.$profile->framework.'.kinds'), true)) {
            Engine::fail('Assessment type is not supported by this curriculum.');
        }
        if ($data['kind'] !== 'integrated_project' && empty($data['subject_id'])) {
            Engine::fail('Select a subject.');
        }
        if (! empty($data['subject_id'])) {
            Subject::where('school_id', $user->school_id)->findOrFail($data['subject_id']);
        }
        if (TeacherAcademicScope::isTeacher($user) && ! Access::allows($user, 'manage')) {
            abort_unless(! empty($data['subject_id']) ? TeacherAcademicScope::canEnterPaper($user, $class->id, $data['subject_id'], $term->id) : TeacherAcademicScope::classIds($user)->contains($class->id), 403);
        }
        $outcomes = Outcome::where('school_id', $user->school_id)->where('profile_id', $profile->id)->whereIn('id', $data['outcome_ids'])->get();
        if ($outcomes->count() !== count(array_unique($data['outcome_ids'])) || $outcomes->contains(fn ($o) => (int) $o->senior !== (int) $class->sort_order || ($data['kind'] !== 'annual_exam' && (int) $term->term_number > 0 && (int) $o->term_number !== (int) $term->term_number) || (! empty($data['subject_id']) && (int) $o->subject_id !== (int) $data['subject_id']))) {
            Engine::fail('Outcomes must belong to this profile, class level, term and subject.');
        }
        $data['rubric'] = Engine::rubric($data['rubric']);
        if (in_array($data['kind'], ['aoi', 'internal_exam', 'annual_exam'], true) && empty($data['questions'])) {
            Engine::fail('Add at least one scenario-based question for this assessment.');
        }
        foreach ($data['questions'] ?? [] as $question) {
            if (empty($question['prompt']) || empty($question['scenario']) || empty($question['outcome_ids']) || array_diff($question['outcome_ids'], $data['outcome_ids']) || empty($question['criterion_keys']) || array_diff($question['criterion_keys'], array_column($data['rubric'], 'key'))) {
                Engine::fail('Each question needs a scenario, prompt, mapped outcomes and rubric criteria.');
            }
        }
        $questionKeys = [];
        foreach ($data['questions'] ?? [] as $index => $question) {
            foreach ($question['criterion_keys'] as $key) {
                if (isset($questionKeys[$key])) {
                    Engine::fail('Use a separate rubric criterion for each question. A criterion cannot be counted twice.');
                }
                $questionKeys[$key] = $index + 1;
            }
        }
        if (! empty($data['questions']) && array_diff(array_column($data['rubric'], 'key'), array_keys($questionKeys))) {
            Engine::fail('Map every rubric criterion to its question.');
        }
        $constructs = [];
        if ($profile->framework === 'uace_aligned') {
            foreach ($data['rubric'] as $criterion) {
                if (empty($criterion['construct_id'])) {
                    Engine::fail('Aligned A-Level criteria must identify a source-verified subject construct.');
                }
                $construct = Construct::where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'subject_id' => $data['subject_id']])->findOrFail($criterion['construct_id']);
                $constructs[$construct->id] = $construct->only(['id', 'code', 'title', 'paper_number', 'bands', 'source_url']);
            }
        }
        $roster = Binding::where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'term_id' => $term->id, 'school_class_id' => $class->id])->pluck('student_id')->all();
        $eligible = $this->classStudents($class, $term->id);
        if (! empty($data['subject_id'])) {
            StudentSubjectSelectionService::constrainStudentsForSubject($eligible, $class, $term->id, $data['subject_id']);
        }
        $roster = array_values(array_intersect($roster, $eligible->pluck('id')->all()));
        if ($data['kind'] === 'integrated_project') {
            if (! in_array((int) $class->sort_order, [3, 4], true) || empty($data['project_id']) || empty($data['project_phase'])) {
                Engine::fail('Integrated project assessment needs an S3/S4 project and a phase.');
            }
            $project = Project::where('school_id', $user->school_id)->findOrFail($data['project_id']);
            $projectProfile = Profile::where('school_id', $user->school_id)->findOrFail($project->profile_id);
            if ($projectProfile->cohort !== $profile->cohort || $profile->academic_year < $project->start_year || $profile->academic_year > $project->end_year) {
                Engine::fail('Project must follow the same cohort through S3 and S4.');
            }
            $roster = array_values(array_intersect($roster, $project->student_ids));
        } elseif (! empty($data['project_id']) || ! empty($data['project_phase'])) {
            Engine::fail('Project phase fields are reserved for the integrated project workflow.');
        }
        if (! $roster) {
            Engine::fail('Assign the class cohort to this curriculum and confirm its subject selections before creating an assessment.');
        }
        if (! empty($data['starts_at']) || ! empty($data['ends_at'])) {
            if (empty($data['starts_at']) || empty($data['ends_at'])) {
                Engine::fail('Provide both timetable start and end times.');
            }
            if (Assessment::where('school_id', $user->school_id)->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
                ->where(fn ($q) => $q->where('school_class_id', $class->id)->when(! empty($data['venue']), fn ($q) => $q->orWhere('venue', $data['venue'])))->exists()) {
                Engine::fail('Timetable overlaps another assessment for this class or venue.');
            }
        }
        $paper = ! empty($data['paper_template']) ? Papers::validate($data['paper_template'], $profile->framework, Subject::where('school_id', $user->school_id)->findOrFail($data['subject_id'])->name, $data['questions'], $data['rubric'], $constructs) : null;
        unset($data['paper_template']);
        $data['roster'] = array_map('intval', $roster);
        $data['policy_snapshot'] = $profile->policy + ['paper_template' => $paper, 'constructs' => $constructs, 'required_construct_ids' => $profile->framework === 'uace_aligned' ? Construct::where(['school_id' => $user->school_id, 'profile_id' => $profile->id, 'subject_id' => $data['subject_id']])->pluck('id')->all() : [], 'question_criteria' => $questionKeys];

        return Assessment::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id, 'created_by' => $user->id, 'status' => 'draft']);
    }

    public function mark(Assessment $assessment, int $studentId, array $scores, string $feedback, array $outcomeScores = [], string $genericSkills = '', string $values = '', array $selectedQuestions = []): Score
    {
        $user = Access::assessment($assessment, 'assess');

        return DB::transaction(function () use ($assessment, $studentId, $scores, $feedback, $outcomeScores, $genericSkills, $values, $selectedQuestions, $user) {
            $a = Assessment::lockForUpdate()->findOrFail($assessment->id);
            $this->open($a);
            if ($a->status !== 'draft') {
                Engine::fail('Only draft assessments can be marked. Use independent moderation for submitted scores.');
            }

            return $this->saveMark($a, $studentId, $scores, $feedback, $outcomeScores, $genericSkills, $values, $selectedQuestions, $user, 'mark', 'Teacher marking');
        });
    }

    public function moderate(Assessment $assessment, int $studentId, array $scores, string $reason, int $expectedRevision, ?array $outcomeScores = null, ?array $selectedQuestions = null): Score
    {
        $user = Access::assessment($assessment, 'approve');

        return DB::transaction(function () use ($assessment, $studentId, $scores, $reason, $expectedRevision, $outcomeScores, $selectedQuestions, $user) {
            $a = Assessment::lockForUpdate()->findOrFail($assessment->id);
            $this->open($a);
            $previous = $a->scores()->where('student_id', $studentId)->firstOrFail();
            if ($a->status !== 'submitted' || (int) $a->created_by === (int) $user->id || (int) $previous->recorded_by === (int) $user->id) {
                Engine::fail('An independent reviewer can moderate submitted assessments only.');
            }
            if ($previous->revision !== $expectedRevision) {
                Engine::fail('These marks changed after you opened them. Reload before moderating.');
            }
            if (mb_strlen(trim($reason)) < 8 || mb_strlen($reason) > 5000) {
                Engine::fail('Provide a clear moderation reason (8–5,000 characters).');
            }

            return $this->saveMark($a, $studentId, $scores, $previous->feedback, $outcomeScores ?? $previous->outcome_scores ?? [], $previous->generic_skills ?? '', $previous->values_comment ?? '', $selectedQuestions ?? $previous->selected_questions ?? [], $user, 'moderate', $reason);
        });
    }

    private function saveMark(Assessment $a, int $studentId, array $scores, string $feedback, array $outcomeScores, string $genericSkills, string $values, array $selectedQuestions, $user, string $action, string $reason): Score
    {
        if (! in_array($studentId, $a->roster, true)) {
            Engine::fail('Learner is outside the frozen assessment roster.');
        }
        Student::where('school_id', $user->school_id)->findOrFail($studentId);
        if (trim($feedback) === '' || mb_strlen($feedback) > 5000 || mb_strlen($genericSkills) > 5000 || mb_strlen($values) > 5000) {
            Engine::fail('Provide feedback and keep each narrative within 5,000 characters.');
        }
        if (array_diff(array_keys($outcomeScores), $a->outcome_ids)) {
            Engine::fail('Outcome achievement must refer to this assessment’s learning outcomes.');
        }
        foreach ($outcomeScores as $value) {
            if ($value !== '' && $value !== null && (! is_numeric($value) || ! is_finite((float) $value) || $value < 0 || $value > 3)) {
                Engine::fail('Learning-outcome scores must be between 0 and 3, independently of percentage marks.');
            }
        }
        $calculation = Papers::score($a->rubric, $a->questions, $a->policy_snapshot['paper_template'] ?? null, $scores, $selectedQuestions);
        $existing = $a->scores()->where('student_id', $studentId)->first();
        $before = $existing?->only(['scores', 'total', 'maximum', 'percentage', 'feedback', 'outcome_scores', 'generic_skills', 'values_comment', 'selected_questions', 'revision']);
        $revision = $existing ? $existing->revision + 1 : 1;
        $score = Score::updateOrCreate(['assessment_id' => $a->id, 'student_id' => $studentId], $calculation + [
            'school_id' => $user->school_id, 'scores' => $scores, 'feedback' => $feedback, 'outcome_scores' => $outcomeScores,
            'generic_skills' => $genericSkills, 'values_comment' => $values, 'selected_questions' => array_map('intval', $selectedQuestions), 'revision' => $revision,
            'recorded_by' => $action === 'moderate' ? $existing->recorded_by : $user->id,
        ]);
        MarkRevision::create(['school_id' => $user->school_id, 'score_id' => $score->id, 'revision' => $revision,
            'action' => $action, 'before' => $before, 'after' => $score->only(['scores', 'total', 'maximum', 'percentage', 'feedback', 'outcome_scores', 'generic_skills', 'values_comment', 'selected_questions', 'revision']),
            'reason' => $reason, 'actor_id' => $user->id]);
        AuditLog::record($user->school_id, 'curriculum.score.'.$action, $score, ['revision' => $revision]);

        return $score;
    }

    public function transition(Assessment $assessment, string $action, string $note = ''): void
    {
        $right = match ($action) {
            'submit' => 'assess','return','approve' => 'approve','publish' => 'publish',default => 'invalid'
        };
        $user = Access::assessment($assessment, $right);
        DB::transaction(function () use ($assessment, $action, $note, $user) {
            $a = Assessment::lockForUpdate()->findOrFail($assessment->id);
            $this->open($a);
            $expected = ['submit' => 'draft', 'return' => 'submitted', 'approve' => 'submitted', 'publish' => 'approved'];
            if (! isset($expected[$action]) || $a->status !== $expected[$action]) {
                Engine::fail('Invalid assessment workflow transition.');
            }
            if (in_array($action, ['approve', 'return'], true) && ($a->created_by === $user->id || $a->scores()->where('recorded_by', $user->id)->exists())) {
                Engine::fail('A different authorized reviewer must approve or return these assessments.');
            }
            if ($action === 'return' && mb_strlen(trim($note)) < 8) {
                Engine::fail('Explain what must be corrected before resubmission.');
            }
            if (in_array($action, ['submit', 'approve', 'publish'], true)) {
                $scores = $a->scores()->whereIn('student_id', $a->roster)->get();
                if (count($a->roster) !== $scores->count()) {
                    Engine::fail('Score and provide feedback for every learner in the roster. Missing scores are not zero.');
                }
                foreach ($scores as $score) {
                    Papers::score($a->rubric, $a->questions, $a->policy_snapshot['paper_template'] ?? null, $score->scores, $score->selected_questions ?? []);
                }
            }
            $changes = match ($action) {
                'submit' => ['status' => 'submitted', 'submitted_at' => now()], 'return' => ['status' => 'draft', 'review_note' => $note, 'submitted_at' => null],
                'approve' => ['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()], 'publish' => ['status' => 'published', 'published_at' => now()]
            };
            if ($action === 'publish') {
                $outcomes = Outcome::where('school_id', $a->school_id)->whereIn('id', $a->outcome_ids)->get(['id', 'code', 'topic', 'outcome', 'competency', 'skills', 'source_url'])->toArray();
                foreach ($a->scores as $score) {
                    $advanced = $a->profile->framework === 'uace_aligned' ? AdvancedEngine::assessmentSubject($a, $score->scores) : null;
                    $score->update(['snapshot' => ['title' => $a->title, 'kind' => $a->kind, 'project_phase' => $a->project_phase, 'rubric' => $a->rubric, 'questions' => $a->questions,
                        'outcomes' => $outcomes, 'policy' => $a->policy_snapshot, 'profile' => $a->profile->only(['name', 'framework', 'cohort', 'academic_year', 'source_url']),
                        'grade' => $advanced ? ['grade' => $advanced['grade'], 'descriptor' => $advanced['reason']] : Engine::grade((float) $score->percentage, $a->policy_snapshot),
                        'outcome_scores' => $score->outcome_scores ?? [], 'generic_skills' => $score->generic_skills, 'values_comment' => $score->values_comment,
                        'revision' => $score->revision, 'selected_questions' => $score->selected_questions ?? [], 'question_scores' => $this->questionScores($a, $score),
                        'constructs' => $a->profile->framework === 'uace_aligned' ? AdvancedEngine::constructs($a, $score->scores) : [],
                        'advanced_subject' => $advanced,
                        'published_at' => now()->toIso8601String()]]);
                }
            }
            $a->update($changes);
            AuditLog::record($user->school_id, 'curriculum.assessment.'.$action, $a, ['note' => $note]);
        });
    }

    private function questionScores(Assessment $assessment, Score $score): array
    {
        $result = [];
        foreach ($assessment->questions as $index => $question) {
            if (($assessment->policy_snapshot['paper_template'] ?? null) && ! in_array($index + 1, $score->selected_questions ?? [], true)) {
                continue;
            }
            $criteria = collect($assessment->rubric)->whereIn('key', $question['criterion_keys']);
            $result[] = ['question' => $index + 1, 'score' => $criteria->sum(fn ($c) => (float) $score->scores[$c['key']]),
                'maximum' => $criteria->sum('maximum'), 'criterion_keys' => $question['criterion_keys']];
        }

        return $result;
    }

    public function evidence(Assessment $assessment, int $studentId, UploadedFile $file, string $method, string $reflection = ''): Evidence
    {
        $user = Access::school($assessment);
        if (in_array($user->role, ['parent', 'student'], true)) {
            abort_unless($user->role === 'student', 403);
            Access::learner(Student::findOrFail($studentId), $assessment->term_id);
        } else {
            Access::assessment($assessment, 'assess');
        }
        $this->open($assessment);
        if ($assessment->status !== 'draft' || ! in_array($studentId, $assessment->roster, true)) {
            Engine::fail('Portfolio evidence is accepted for rostered learners while this assessment is in draft.');
        }
        Validator::make(['file' => $file, 'method' => $method, 'reflection' => $reflection], ['file' => 'required|file|max:10240|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,csv,jpg,jpeg,png,webp,gif|extensions:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,csv,jpg,jpeg,png,webp,gif', 'method' => 'required|in:observation,conversation,product', 'reflection' => 'nullable|string|max:5000'])->validate();
        $path = $file->store('curriculum-evidence/'.$user->school_id, 'local');
        if (! $path || ! Storage::disk('local')->exists($path)) {
            Engine::fail('Evidence could not be stored.');
        }
        try {
            return Evidence::create(['school_id' => $user->school_id, 'assessment_id' => $assessment->id, 'student_id' => $studentId, 'path' => $path,
                'filename' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($file->getClientOriginalName())), 0, 200), 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'method' => $method, 'reflection' => $reflection, 'uploaded_by' => $user->id]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function project(Profile $profile, array $input): Project
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'manage'), 403);
        $data = Validator::make($input, ['title' => 'required|string|max:255', 'theme' => 'required|string|max:5000', 'source_url' => 'required|url:https|max:1000',
            'start_year' => 'required|integer|min:2020|max:2100', 'end_year' => 'required|integer|gte:start_year', 'student_ids' => 'required|array|min:1', 'student_ids.*' => 'integer', 'milestones' => 'required|array'])->validate();
        if ($profile->framework !== 'uce_cbc' || (int) $data['end_year'] !== (int) $data['start_year'] + 1) {
            Engine::fail('Integrated projects span the S3–S4 cohort over two academic years.');
        }
        if (Binding::where('school_id', $user->school_id)->where('profile_id', $profile->id)->whereIn('student_id', $data['student_ids'])->distinct()->count('student_id') !== count(array_unique($data['student_ids']))) {
            Engine::fail('Project members must belong to this curriculum cohort.');
        }
        foreach (['planning', 'implementation', 'reporting', 'dissemination'] as $phase) {
            if (empty($data['milestones'][$phase]['due']) || empty($data['milestones'][$phase]['description'])) {
                Engine::fail('Provide a description and source-verified deadline for all four project phases.');
            }
            Validator::make($data['milestones'][$phase], ['due' => 'required|date', 'description' => 'required|string|max:2000'])->validate();
        }

        return Project::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id, 'created_by' => $user->id]);
    }

    public function official(Profile $profile, array $input): OfficialResult
    {
        $user = Access::school($profile);
        abort_unless(Access::allows($user, 'official'), 403);
        $data = Validator::make($input, ['student_id' => 'required|integer', 'subject_id' => 'nullable|integer', 'component' => 'required|in:subject,project',
            'exam_year' => 'required|integer|min:2024|max:2100', 'candidate_number' => 'required|string|max:80', 'grade' => 'required|string|max:10', 'reference' => 'required|string|max:255'])->validate();
        if (! Binding::where(['school_id' => $user->school_id, 'student_id' => $data['student_id'], 'profile_id' => $profile->id])->exists()) {
            Engine::fail('Official result learner must be bound to this profile.');
        }
        if (! array_key_exists($data['grade'], config('secondary-curriculum.frameworks.'.$profile->framework.'.official_grades', []))) {
            Engine::fail('Unsupported official result grade for this framework.');
        }
        if ($data['component'] === 'subject') {
            Subject::where('school_id', $user->school_id)->findOrFail($data['subject_id'] ?? 0);
        } elseif ($profile->framework !== 'uce_cbc' || ! empty($data['subject_id'])) {
            Engine::fail('Standalone UCE project results have no subject ID.');
        }
        if ((int) $data['exam_year'] !== (int) $profile->academic_year) {
            Engine::fail('Official result year must match the profile year.');
        }
        if (OfficialResult::where('school_id', $user->school_id)->where('student_id', $data['student_id'])->where('exam_year', $data['exam_year'])->where('component', $data['component'])->where('subject_id', $data['subject_id'] ?? null)->exists()) {
            Engine::fail('An official result already exists. Preserve it; resolve corrections through a verified amendment rather than overwriting.');
        }

        return OfficialResult::create($data + ['school_id' => $user->school_id, 'profile_id' => $profile->id, 'recorded_by' => $user->id]);
    }

    public function verifyOfficial(OfficialResult $result): void
    {
        $user = Access::school($result);
        abort_unless(Access::allows($user, 'official'), 403);
        if ($result->recorded_by === $user->id || $result->verified_at) {
            Engine::fail('A different authorized officer must verify an unverified UNEB result.');
        }
        $result->update(['verified_by' => $user->id, 'verified_at' => now()]);
        AuditLog::record($user->school_id, 'curriculum.uneb_result.verified', $result);
    }

    public function classStudents(SchoolClass $class, int $termId)
    {
        return Student::where('school_id', $class->school_id)->where('status', 'active')->where(fn ($q) => $q
            ->whereHas('enrolments', fn ($q) => $q->where('school_id', $class->school_id)->where('term_id', $termId)->where('school_class_id', $class->id))
            ->orWhere(fn ($q) => $q->whereDoesntHave('enrolments', fn ($q) => $q->where('term_id', $termId))->where('school_class_id', $class->id)));
    }

    private function open(Assessment $assessment): void
    {
        if (! $assessment->term->isOpen() || $assessment->term->isLocked()) {
            Engine::fail('Assessment term is closed or locked. Historical records cannot be changed.');
        }
    }
}
