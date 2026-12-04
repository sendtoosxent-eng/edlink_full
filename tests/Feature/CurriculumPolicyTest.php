<?php

use App\Services\Curriculum\AdvancedEngine;
use App\Services\Curriculum\Calculations;
use App\Services\Curriculum\Engine;
use App\Services\Curriculum\Papers;
use App\Services\Curriculum\PolicyCatalog;
use Illuminate\Validation\ValidationException;

it('uses the published school annual grade boundaries without creating UNEB cutoffs', function (float $score, string $grade) {
    $policy = PolicyCatalog::get('ncdc_annual_2022_v1');
    expect(PolicyCatalog::classify($score, $policy)['grade'])->toBe($grade)
        ->and($policy['source']['sha256'])->toHaveLength(64)
        ->and($policy['ranking'])->toBeFalse();
})->with([[0.0, 'G'], [29.99, 'G'], [30.0, 'F'], [39.0, 'F'], [40.0, 'E'], [49.0, 'E'], [50.0, 'D'], [59.0, 'D'], [60.0, 'C'], [69.0, 'C'], [70.0, 'B'], [79.0, 'B'], [80.0, 'A'], [89.0, 'A'], [90.0, 'A*'], [100.0, 'A*']]);

it('flags published interval gaps and does not round decimals into an invented grade', function () {
    expect(Calculations::annual(19.5, 70)['achievement']['status'])->toBe('review_required')
        ->and(Calculations::competency([1, 2], [1 => 2.49, 2 => 2.5])['achievement']['status'])->toBe('review_required')
        ->and(AdvancedEngine::subject([5, 5, 4, 4])['grade'])->toBe('B')
        ->and(AdvancedEngine::subject([5, 5, 5, 5, 5, 4, 3])['grade'])->toBe('Review required');
});

it('averages complete outcome scores independently of percentage marks', function () {
    $result = Calculations::competency([11, 12], [11 => 2, 12 => 3]);
    expect($result['score'])->toBe(2.5)->and($result['achievement']['identifier'])->toBe(3)
        ->and(Calculations::competency([11, 12], [11 => 0])['score'])->toBeNull()
        ->and(Calculations::competency([11], [11 => 0])['score'])->toBe(0.0)
        ->and(Calculations::annual(null, 80)['score'])->toBeNull();
});

it('requires an approved CA source manifest and preserves its trace and precision', function () {
    $rule = ['school_id' => 1, 'student_id' => 2, 'subject_id' => 3, 'academic_year' => 2026, 'approved_by' => 8, 'reference' => 'School assessment committee 2026-01', 'version' => '1', 'method' => 'mean_percentage', 'rounding' => 'none', 'allowed_sources' => ['aoi']];
    $record = ['id' => 5, 'school_id' => 1, 'student_id' => 2, 'subject_id' => 3, 'academic_year' => 2026, 'kind' => 'aoi', 'status' => 'published', 'score' => 1, 'maximum' => 3, 'reference' => 'assessment:5/score:6', 'revision' => 2];
    $result = Calculations::continuous([$record], [5], $rule);
    expect($result['score'])->toEqualWithDelta(100 / 3, 0.000000001)->and($result['trace'][0]['revision'])->toBe(2)
        ->and(Calculations::continuous([$record], [5, 6], $rule)['score'])->toBeNull()
        ->and(Calculations::continuous([array_replace($record, ['score' => 0])], [5], $rule)['score'])->toBe(0.0)
        ->and(Calculations::continuous([$record], [5], array_replace($rule, ['rounding' => 'half_up_2']))['score'])->toBe(33.33);
    expect(fn () => Calculations::continuous([array_replace($record, ['school_id' => 9])], [5], $rule))->toThrow(ValidationException::class);
    expect(fn () => Calculations::continuous([$record], [5], array_replace($rule, ['reference' => ''])))->toThrow(ValidationException::class);
});

it('distinguishes equal assessment means from combined raw-score aggregation', function () {
    $rule = ['school_id' => 1, 'student_id' => 2, 'subject_id' => 3, 'academic_year' => 2026, 'approved_by' => 8, 'reference' => 'Approved school rule', 'version' => '1', 'method' => 'mean_percentage', 'rounding' => 'none', 'allowed_sources' => ['aoi']];
    $base = ['school_id' => 1, 'student_id' => 2, 'subject_id' => 3, 'academic_year' => 2026, 'kind' => 'aoi', 'status' => 'published', 'reference' => 'assessment source', 'revision' => 1];
    $records = [$base + ['id' => 1, 'score' => 1, 'maximum' => 2], $base + ['id' => 2, 'score' => 9, 'maximum' => 10]];
    expect(Calculations::continuous($records, [1, 2], $rule)['score'])->toBe(70.0)
        ->and(Calculations::continuous($records, [1, 2], array_replace($rule, ['method' => 'sum_scores']))['score'])->toEqualWithDelta(1000 / 12, 0.000000001);
});

it('scores only permitted question choices and retains partial marks without zeroing optional answers', function () {
    $questions = [['criterion_keys' => ['a']], ['criterion_keys' => ['b']], ['criterion_keys' => ['c']]];
    $rubric = [['key' => 'a', 'label' => 'A', 'maximum' => 4, 'descriptor' => 'Criteria A'], ['key' => 'b', 'label' => 'B', 'maximum' => 4, 'descriptor' => 'Criteria B'], ['key' => 'c', 'label' => 'C', 'maximum' => 4, 'descriptor' => 'Criteria C']];
    $template = ['sections' => ['A' => ['attempt' => 1], 'B' => ['attempt' => 1]], 'question_sections' => ['A' => [1], 'B' => [2, 3]]];
    $result = Papers::score($rubric, $questions, $template, ['a' => 2.75, 'c' => 3.5], [1, 3]);
    expect($result['total'])->toBe(6.25)->and($result['maximum'])->toBe(8.0);
    expect(fn () => Papers::score($rubric, $questions, $template, ['a' => 2, 'b' => 2, 'c' => 3], [1, 2, 3]))->toThrow(ValidationException::class);
    expect(fn () => Papers::score($rubric, $questions, $template, ['a' => 2], [1, 3]))->toThrow(ValidationException::class);
});

it('rejects non-finite and out-of-range competency and annual scores', function () {
    foreach ([-1, 3.01, INF, NAN, 'invalid'] as $score) {
        expect(fn () => Calculations::competency([1], [1 => $score]))->toThrow(ValidationException::class);
    }
    expect(fn () => Calculations::annual(20.1, 80))->toThrow(ValidationException::class);
});

it('respects an explicitly approved rubric minimum while retaining decimal partial credit', function () {
    $rubric = [['key' => 'reasoning', 'label' => 'Reasoning', 'minimum' => 1, 'maximum' => 5, 'descriptor' => 'Synthetic fixture for source-defined minima.']];
    expect(Engine::score($rubric, ['reasoning' => 2.75])['total'])->toBe(2.75);
    expect(fn () => Engine::score($rubric, ['reasoning' => 0]))->toThrow(ValidationException::class);
});

// NCDC 2022 sample term-three report, PDF page 6. Inputs are already /20 and /80 contributions.
it('reproduces the published NCDC annual report examples', function (int $formative, int $exam, int $total, string $grade) {
    $result = Calculations::annual($formative, $exam);
    expect($result['score'])->toBe((float) $total)
        ->and($result['achievement']['grade'])->toBe($grade)
        ->and($result['policy']['source']['id'])->toBe('ncdc-report-2022')
        ->and($result['policy']['ranking'])->toBeFalse();
})->with([
    'Mathematics' => [19, 75, 94, 'A*'], 'English' => [16, 44, 60, 'C'],
    'IRE / CRE' => [11, 50, 61, 'C'], 'PE' => [14, 68, 82, 'A'],
    // The source prints 29 for Biology, although 10 + 9 = 19. Preserve correct arithmetic.
    'Biology (source total discrepancy)' => [10, 9, 19, 'G'], 'Geography' => [18, 32, 50, 'D'],
    'History' => [17, 75, 92, 'A*'], 'Physics' => [12, 73, 85, 'A'],
    'Chemistry' => [12, 70, 82, 'A'], 'Entrepreneurship' => [14, 65, 79, 'B'],
    'Kiswahili' => [12, 60, 72, 'B'], 'Elective' => [17, 25, 42, 'E'],
]);
