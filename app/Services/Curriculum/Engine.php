<?php

namespace App\Services\Curriculum;

use Illuminate\Validation\ValidationException;

class Engine
{
    public static function fail(string $message, string $field = 'curriculum'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function policy(array $policy, string $framework): array
    {
        $definition = config('secondary-curriculum.frameworks.'.$framework);
        if (! $definition) {
            self::fail('Select a supported curriculum framework.');
        }
        $bands = $policy['bands'] ?? [];
        $previous = 0.0;
        foreach ($bands as $band) {
            if (! isset($band['minimum'], $band['maximum'], $band['grade'], $band['descriptor'])
                || ! is_numeric($band['minimum']) || ! is_numeric($band['maximum'])
                || abs((float) $band['minimum'] - $previous) > 0.00001
                || (float) $band['maximum'] <= $previous || (float) $band['maximum'] > 100
                || trim($band['grade']) === '' || mb_strlen($band['grade']) > 10 || mb_strlen($band['descriptor']) > 500) {
                self::fail('School grade bands must cover 0–100 continuously, with ascending, non-overlapping boundaries and descriptions.');
            }
            if ($framework === 'uce_cbc' && preg_match('/^[DCPF][1-9]$/i', $band['grade'])) {
                self::fail('D1–F9 cannot be used for a CBC cohort. Keep it in a legacy profile.');
            }
            $previous = (float) $band['maximum'];
        }
        if ($bands && abs($previous - 100) > 0.00001) {
            self::fail('School grade bands must end at 100.');
        }
        $weights = $policy['internal_weights'] ?? [];
        if (! is_array($weights) || ($weights && (count(array_filter($weights, 'is_numeric')) !== count($weights) || abs(array_sum($weights) - 100) > 0.00001))) {
            self::fail('Configured internal assessment weights must total 100. Leave empty to report components separately.');
        }
        foreach ($weights as $kind => $weight) {
            if (! in_array($kind, $definition['kinds'], true) || $kind === 'integrated_project' || ! is_numeric($weight) || $weight <= 0 || $weight > 100) {
                self::fail('Internal weights must use supported assessment types; the integrated project is reported separately.');
            }
        }

        return ['bands' => $bands, 'internal_weights' => $weights,
            'grading_basis' => 'school_internal', 'version' => 2, 'contexts' => PolicyCatalog::suite($framework)];
    }

    public static function grade(?float $percentage, array $policy): array
    {
        if ($percentage === null) {
            return ['grade' => 'Incomplete', 'descriptor' => 'Required assessment evidence is missing.'];
        }
        $bands = $policy['bands'] ?? [];
        foreach ($bands as $band) {
            if ($percentage >= (float) $band['minimum'] && ($percentage < (float) $band['maximum'] || ($percentage === 100.0 && (float) $band['maximum'] === 100.0))) {
                return ['grade' => $band['grade'], 'descriptor' => $band['descriptor']];
            }
        }

        return ['grade' => 'Not configured', 'descriptor' => 'No school assessment boundaries have been configured; no official UNEB grade is inferred.'];
    }

    public static function rubric(array $rubric): array
    {
        if (! $rubric || count($rubric) > 100) {
            self::fail('Add between 1 and 100 rubric criteria.');
        }
        $seen = [];
        foreach ($rubric as $index => $criterion) {
            if (! is_array($criterion)) {
                self::fail('Each rubric criterion must contain its scoring fields.');
            }
            if (($criterion['minimum'] ?? null) === '') {
                unset($criterion['minimum']);
                $rubric[$index] = $criterion;
            }
            if (! isset($criterion['key'], $criterion['label'], $criterion['maximum'], $criterion['descriptor'])
                || ! preg_match('/\A[a-zA-Z0-9_-]{1,40}\z/', $criterion['key']) || isset($seen[$criterion['key']])
                || trim($criterion['label']) === '' || trim($criterion['descriptor']) === ''
                || ! is_numeric($criterion['maximum']) || ! is_finite((float) $criterion['maximum']) || $criterion['maximum'] <= 0 || $criterion['maximum'] > 10000) {
                self::fail('Each rubric needs a unique key, criterion, scoring description and positive maximum.');
            }
            if (isset($criterion['minimum']) && (! is_numeric($criterion['minimum']) || ! is_finite((float) $criterion['minimum']) || $criterion['minimum'] < 0 || $criterion['minimum'] > $criterion['maximum'])) {
                self::fail('A rubric minimum must be between zero and its maximum, using the approved scoring guidance.');
            }
            $seen[$criterion['key']] = true;
        }

        return $rubric;
    }

    public static function score(array $rubric, array $scores): array
    {
        self::rubric($rubric);
        $keys = array_column($rubric, 'key');
        if (array_diff(array_keys($scores), $keys) || array_diff($keys, array_keys($scores))) {
            self::fail('Score every rubric criterion. Missing marks are not treated as zero.');
        }
        $total = 0.0;
        $maximum = 0.0;
        foreach ($rubric as $criterion) {
            $score = $scores[$criterion['key']];
            if (! is_numeric($score) || ! is_finite((float) $score) || $score < ($criterion['minimum'] ?? 0) || $score > $criterion['maximum']) {
                self::fail('A rubric score is outside its permitted range.');
            }
            $total += (float) $score;
            $maximum += (float) $criterion['maximum'];
        }

        return ['total' => round($total, 4), 'maximum' => round($maximum, 4), 'percentage' => round($total / $maximum * 100, 4)];
    }

    public static function internal(array $components, array $policy): array
    {
        $weights = $policy['internal_weights'] ?? [];
        if (! $weights) {
            return ['percentage' => null, 'complete' => false, 'reason' => 'School internal weighting is not configured.'];
        }
        $total = 0.0;
        foreach ($weights as $kind => $weight) {
            if (! isset($components[$kind]) || $components[$kind] === []) {
                return ['percentage' => null, 'complete' => false, 'reason' => 'Missing required '.$kind.' assessment.'];
            }
            $total += array_sum($components[$kind]) / count($components[$kind]) * $weight / 100;
        }

        return ['percentage' => round($total, 2), 'complete' => true, 'reason' => 'School-configured internal result; not an official UNEB award.'];
    }

    public static function uceForecast(?float $ca, ?float $exam): ?float
    {
        if ($ca === null || $exam === null) {
            return null;
        }
        if ($ca < 0 || $ca > 100 || $exam < 0 || $exam > 100) {
            self::fail('CA and end-of-cycle percentages must each be between 0 and 100.');
        }

        return round($ca * 0.2 + $exam * 0.8, 2);
    }
}
