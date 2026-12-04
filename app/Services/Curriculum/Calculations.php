<?php

namespace App\Services\Curriculum;

/** Pure calculations. Null means missing; zero is an assessed score. */
class Calculations
{
    public static function competency(array $expected, array $scores, ?array $policy = null): array
    {
        $policy ??= PolicyCatalog::get('ncdc_term_2022_v1');
        if (! $expected || count($expected) !== count(array_unique($expected))) {
            Engine::fail('Declare each required learning outcome exactly once.');
        }
        $missing = [];
        $inputs = [];
        foreach ($expected as $id) {
            $value = $scores[$id] ?? null;
            if ($value === null || $value === '') {
                $missing[] = $id;

                continue;
            }
            self::range($value, 0, 3);
            $inputs[$id] = (float) $value;
        }
        $mean = $missing ? null : array_sum($inputs) / count($expected);

        return ['score' => $mean, 'missing' => $missing, 'inputs' => $inputs, 'method' => 'mean_learning_outcome_scores', 'policy' => $policy,
            'achievement' => PolicyCatalog::classify($mean, $policy), 'rounding' => 'none'];
    }

    /** Inputs are contributions already assessed out of 20 and 80, as the NCDC template prints. */
    public static function annual(mixed $formative, mixed $summative, ?array $policy = null): array
    {
        $policy ??= PolicyCatalog::get('ncdc_annual_2022_v1');
        if ($policy['context'] !== 'lower_secondary_end_of_year') {
            Engine::fail('Annual school reporting requires its own NCDC policy.');
        }
        $missing = [];
        foreach (['formative' => [$formative, 20], 'summative' => [$summative, 80]] as $key => [$value, $maximum]) {
            if ($value === null || $value === '') {
                $missing[] = $key;
            } else {
                self::range($value, 0, $maximum);
            }
        }
        $score = $missing ? null : (float) $formative + (float) $summative;

        return ['score' => $score, 'formative' => $formative, 'summative' => $summative, 'missing' => $missing,
            'achievement' => PolicyCatalog::classify($score, $policy), 'policy' => $policy, 'method' => 'sum_20_80_contributions', 'rounding' => 'none'];
    }

    /** A school-approved calculation, never an inferred UNEB submission algorithm. */
    public static function continuous(array $records, array $requiredIds, array $rule): array
    {
        if (! $requiredIds || count($requiredIds) !== count(array_unique($requiredIds))) {
            Engine::fail('Specify a unique manifest of required CA record IDs.');
        }
        if (empty($rule['reference']) || empty($rule['approved_by']) || empty($rule['version'])
            || ! in_array($rule['method'] ?? '', ['mean_percentage', 'sum_scores'], true)
            || ! isset($rule['academic_year'], $rule['school_id'], $rule['student_id'], $rule['subject_id'])
            || ! in_array($rule['rounding'] ?? '', ['none', 'half_up_2'], true)) {
            Engine::fail('CA needs a versioned, approved rule with source reference, year, learner, subject and explicit rounding.');
        }
        $indexed = [];
        foreach ($records as $record) {
            if (isset($indexed[$record['id']])) {
                Engine::fail('A CA source record was supplied more than once.');
            }
            $indexed[$record['id']] = $record;
        }
        $missing = [];
        $trace = [];
        foreach ($requiredIds as $id) {
            $r = $indexed[$id] ?? null;
            if (! $r || ! in_array($r['status'] ?? '', ['approved', 'published'], true) || ! isset($r['score'], $r['maximum'])) {
                $missing[] = $id;

                continue;
            }
            foreach (['academic_year', 'school_id', 'student_id', 'subject_id'] as $key) {
                if ((int) ($r[$key] ?? 0) !== (int) $rule[$key]) {
                    Engine::fail('CA source records must match the declared school, learner, subject and academic year.');
                }
            }
            if (! in_array($r['kind'] ?? '', $rule['allowed_sources'] ?? [], true) || empty($r['reference']) || empty($r['revision'])) {
                Engine::fail('CA record has an unapproved source type or lacks evidence/revision provenance.');
            }
            if (! is_numeric($r['maximum']) || $r['maximum'] <= 0) {
                Engine::fail('CA source maximum must be positive.');
            }
            self::range($r['score'], 0, $r['maximum']);
            $trace[] = $r + ['percentage' => (float) $r['score'] / (float) $r['maximum'] * 100];
        }
        $raw = null;
        if (! $missing) {
            $raw = $rule['method'] === 'mean_percentage'
                ? array_sum(array_column($trace, 'percentage')) / count($trace)
                : array_sum(array_column($trace, 'score')) / array_sum(array_column($trace, 'maximum')) * 100;
        }
        $score = $raw === null ? null : ($rule['rounding'] === 'half_up_2' ? round($raw, 2, PHP_ROUND_HALF_UP) : $raw);

        return ['status' => $missing ? 'incomplete' : 'complete', 'score' => $score, 'unrounded_score' => $raw,
            'missing' => $missing, 'required_ids' => $requiredIds, 'trace' => $trace, 'rule' => $rule, 'basis' => 'school_approved_internal_ca'];
    }

    private static function range(mixed $score, float $minimum, float $maximum): void
    {
        if (! is_numeric($score) || ! is_finite((float) $score) || $score < $minimum || $score > $maximum) {
            Engine::fail('Assessment score is outside its permitted range.');
        }
    }
}
