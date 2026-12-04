<?php

namespace App\Services\Curriculum;

use App\Models\Curriculum\Assessment;

class AdvancedEngine
{
    // NCDC July 2026 assessment framework, Tables 5 and 6. These are grade weights,
    // not percentage thresholds, admission points or an automatic UNEB award.
    public static function subject(array $constructWeights): array
    {
        if (! $constructWeights || in_array(null, $constructWeights, true)) {
            return ['grade' => 'Incomplete', 'average_weight' => null, 'reason' => 'Every required construct needs a verified achievement weight.'];
        }
        foreach ($constructWeights as $weight) {
            if (! is_int($weight) || $weight < 1 || $weight > 5) {
                Engine::fail('Construct achievement weights must be whole numbers from 1 to 5.');
            }
        }
        $average = array_sum($constructWeights) / count($constructWeights);
        foreach (['A' => [4.6, 5.0], 'B' => [3.7, 4.5], 'C' => [2.8, 3.6], 'D' => [1.9, 2.7], 'E' => [1.0, 1.8]] as $grade => [$minimum,$maximum]) {
            if ($average >= $minimum && $average <= $maximum) {
                return ['grade' => $grade, 'average_weight' => round($average, 4), 'reason' => 'NCDC 2026 construct-weight school result; not an official UNEB award.'];
            }
        }

        // The printed ranges contain decimal gaps. Do not invent a rounding rule.
        return ['grade' => 'Review required', 'average_weight' => round($average, 4), 'reason' => 'Average falls between published NCDC intervals. Obtain the applicable verified rounding guidance before assigning a grade.'];
    }

    public static function assessmentSubject(Assessment $assessment, array $scores): array
    {
        $constructs = self::constructs($assessment, $scores);
        $required = $assessment->policy_snapshot['required_construct_ids'] ?? [];
        if (! $required || array_diff($required, array_column($constructs, 'id'))) {
            return ['grade' => 'Incomplete', 'average_weight' => null, 'reason' => 'This assessment does not cover every required subject construct.'];
        }

        return self::subject(array_column($constructs, 'achievement_weight'));
    }

    public static function bands(array $bands): array
    {
        if (count($bands) !== 5) {
            Engine::fail('Provide five source-verified construct bands, with achievement weights 1 through 5.');
        }
        $previous = null;
        $seen = [];
        foreach ($bands as $band) {
            if (! isset($band['minimum'],$band['maximum'],$band['weight'],$band['descriptor']) || ! is_numeric($band['minimum']) || ! is_numeric($band['maximum'])
                || $band['minimum'] < 0 || $band['maximum'] < $band['minimum'] || ($previous !== null && $band['minimum'] <= $previous)
                || ! in_array((int) $band['weight'], [1, 2, 3, 4, 5], true) || isset($seen[$band['weight']]) || ! is_string($band['descriptor']) || trim($band['descriptor']) === '') {
                Engine::fail('Construct bands require non-overlapping inclusive raw-score ranges, unique achievement weights and descriptors.');
            }
            $previous = (float) $band['maximum'];
            $seen[$band['weight']] = true;
        }

        return $bands;
    }

    public static function constructs(Assessment $assessment, array $scores): array
    {
        $groups = collect($assessment->rubric)->filter(fn ($c) => array_key_exists($c['key'], $scores))->groupBy('construct_id');
        $result = [];
        foreach ($groups as $constructId => $criteria) {
            $frozen = $assessment->policy_snapshot['constructs'][$constructId] ?? null;
            if (! $frozen) {
                Engine::fail('The assessment has no frozen construct grading policy.');
            }
            $construct = (object) $frozen;
            $total = $criteria->sum(fn ($c) => (float) ($scores[$c['key']] ?? 0));
            $maximum = $criteria->sum('maximum');
            $weight = null;
            $descriptor = 'No verified construct band matches this raw score.';
            foreach ($construct->bands as $band) {
                if (abs(max(array_column($construct->bands, 'maximum')) - $maximum) < 0.00001 && $total >= (float) $band['minimum'] && $total <= (float) $band['maximum']) {
                    $weight = (int) $band['weight'];
                    $descriptor = $band['descriptor'];
                    break;
                }
            }
            $result[] = ['id' => $construct->id, 'code' => $construct->code, 'title' => $construct->title, 'paper_number' => $construct->paper_number,
                'raw_score' => $total, 'maximum' => $maximum, 'achievement_weight' => $weight, 'descriptor' => $descriptor, 'source_url' => $construct->source_url, 'bands' => $construct->bands];
        }

        return $result;
    }
}
