<?php

namespace App\Services\Curriculum;

class PolicyCatalog
{
    public static function source(string $id, string $pages): array
    {
        $source = config('curriculum-sources.'.$id);
        if (! $source) {
            Engine::fail('The assessment source is not in the verified catalogue.');
        }

        return $source + ['pages' => $pages];
    }

    public static function get(string $key): array
    {
        $report = self::source('ncdc-report-2022', '5–7');
        $common = ['key' => $key, 'implementation_version' => 1, 'national_certification' => false];

        return $common + match ($key) {
            'classroom_topic_0_3_v1' => [
                'context' => 'classroom_achievement', 'framework' => 'uce_cbc',
                'source' => self::source('ncdc-geography-syllabus', '121–122'),
                'identifiers' => [0 => 'No learning outcome achieved', 1 => 'Some learning outcomes achieved, but insufficient for overall achievement',
                    2 => 'Most learning outcomes achieved, enough for overall achievement', 3 => 'All learning outcomes achieved with ease'],
                'percentage_conversion' => null, 'requires_teacher_judgement' => true,
            ],
            'ncdc_term_2022_v1' => [
                'context' => 'lower_secondary_term', 'framework' => 'uce_cbc', 'source' => $report,
                'aggregation' => 'mean_learning_outcome_scores', 'ranking' => false,
                'bands' => [
                    ['minimum' => 0.9, 'maximum' => 1.49, 'identifier' => 1, 'grade' => 'Basic', 'descriptor' => 'Few learning outcomes achieved; insufficient for overall achievement.'],
                    ['minimum' => 1.5, 'maximum' => 2.49, 'identifier' => 2, 'grade' => 'Moderate', 'descriptor' => 'Many learning outcomes achieved; enough for overall achievement.'],
                    ['minimum' => 2.5, 'maximum' => 3.0, 'identifier' => 3, 'grade' => 'Outstanding', 'descriptor' => 'Most or all learning outcomes achieved for overall achievement.'],
                ],
                'rounding' => 'none', 'uncovered_score' => 'review_required',
            ],
            'ncdc_annual_2022_v1' => [
                'context' => 'lower_secondary_end_of_year', 'framework' => 'uce_cbc', 'source' => $report,
                'guidance' => self::source('ncdc-guidance-2022', '1'), 'ranking' => false,
                'formative_maximum' => 20, 'summative_maximum' => 80,
                'rounding' => 'none', 'uncovered_score' => 'review_required',
                'bands' => [
                    ['grade' => 'G', 'minimum' => 0, 'maximum' => 30, 'upper_exclusive' => true, 'published_range' => '<30', 'descriptor' => 'Achieved very few or no competencies.'],
                    ['grade' => 'F', 'minimum' => 30, 'maximum' => 39, 'published_range' => '30–39', 'descriptor' => 'Achieved a number of competencies but not enough to make him/her competent across the subject.'],
                    ['grade' => 'E', 'minimum' => 40, 'maximum' => 49, 'published_range' => '40–49', 'descriptor' => 'Achieved the bear minimum number of competencies in the subject, just enough to exhibit the required knowledge and skills.'],
                    ['grade' => 'D', 'minimum' => 50, 'maximum' => 59, 'published_range' => '50–59', 'descriptor' => 'Achieved a basic number of competencies in the subject.'],
                    ['grade' => 'C', 'minimum' => 60, 'maximum' => 69, 'published_range' => '60–69', 'descriptor' => 'Achieved a good number of competencies in the subject.'],
                    ['grade' => 'B', 'minimum' => 70, 'maximum' => 79, 'published_range' => '70–79', 'descriptor' => 'Achieved MOST but not all competencies well. The learner is very good in a number of areas in the subject.'],
                    ['grade' => 'A', 'minimum' => 80, 'maximum' => 89, 'published_range' => '80–89', 'descriptor' => 'Achieved MOST or ALL competencies exceedingly well. The learner is excellent in most or all areas of the subject.'],
                    ['grade' => 'A*', 'minimum' => 90, 'maximum' => 100, 'published_range' => '90–100', 'descriptor' => 'Achieved MOST or ALL competencies in the subject exceptionally well. The learner is outstanding in most or all areas of the subject.'],
                ],
            ],
            'uce_official_record_v1' => [
                'context' => 'official_uce_record', 'framework' => 'uce_cbc', 'calculation' => 'record_and_independently_verify_issued_result',
                'percentage_thresholds' => null, 'source' => self::source('uneb-ca-2026', '1–2'),
                'grades' => config('secondary-curriculum.frameworks.uce_cbc.official_grades'),
            ],
            'ncdc_advanced_2026_v1' => [
                'context' => 'aligned_advanced_secondary', 'framework' => 'uace_aligned',
                'source' => self::source('ncdc-advanced-framework-2026', '17–18, tables 5–6'),
                'aggregation' => 'mean_construct_weights', 'weights' => [1 => 'Elementary', 2 => 'Basic', 3 => 'Satisfactory', 4 => 'Outstanding', 5 => 'Exceptional'],
                'bands' => [['minimum' => 1, 'maximum' => 1.8, 'grade' => 'E'], ['minimum' => 1.9, 'maximum' => 2.7, 'grade' => 'D'],
                    ['minimum' => 2.8, 'maximum' => 3.6, 'grade' => 'C'], ['minimum' => 3.7, 'maximum' => 4.5, 'grade' => 'B'], ['minimum' => 4.6, 'maximum' => 5, 'grade' => 'A']],
                'rounding' => 'none', 'uncovered_score' => 'review_required', 'requires_subject_guidelines' => true,
            ],
            'legacy_snapshot_v1' => ['context' => 'legacy', 'framework' => 'legacy', 'calculation' => 'frozen_school_grading_snapshot'],
            default => Engine::fail('Unknown assessment policy version.'),
        };
    }

    public static function suite(string $framework): array
    {
        $keys = match ($framework) {
            'uce_cbc' => ['classroom_topic_0_3_v1', 'ncdc_term_2022_v1', 'ncdc_annual_2022_v1', 'uce_official_record_v1'],
            'uace_aligned' => ['ncdc_advanced_2026_v1'],
            default => ['legacy_snapshot_v1'],
        };

        return collect($keys)->mapWithKeys(fn ($key) => [self::get($key)['context'] => self::get($key)])->all();
    }

    public static function classify(?float $score, array $policy): array
    {
        if ($score === null) {
            return ['status' => 'incomplete', 'grade' => 'Incomplete', 'identifier' => null, 'descriptor' => 'Required assessment evidence is missing.'];
        }
        foreach ($policy['bands'] ?? [] as $band) {
            if ($score >= $band['minimum'] && (($band['upper_exclusive'] ?? false) ? $score < $band['maximum'] : $score <= $band['maximum'])) {
                return ['status' => 'complete', 'grade' => $band['grade'], 'identifier' => $band['identifier'] ?? null, 'descriptor' => $band['descriptor'] ?? 'Construct-based school result.'];
            }
        }

        return ['status' => 'review_required', 'grade' => 'Review required', 'identifier' => null, 'descriptor' => 'Score falls outside the published intervals; no unverified rounding rule has been applied.'];
    }
}
