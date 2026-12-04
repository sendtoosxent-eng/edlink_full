<?php

namespace App\Services\Curriculum;

class Papers
{
    public static function validate(string $key, string $framework, string $subjectName, array $questions, array $rubric, array $constructs): array
    {
        $template = config('curriculum-paper-templates.'.$key);
        if (! $template || $template['framework'] !== $framework || ! in_array(strtolower(trim($subjectName)), $template['subject_names'], true)) {
            Engine::fail('The paper template must match the selected curriculum and subject.');
        }
        if (count($questions) !== array_sum(array_column($template['sections'], 'items'))) {
            Engine::fail('Question count does not match the verified paper structure.');
        }
        $sections = [];
        foreach ($questions as $index => $q) {
            $section = $q['section'] ?? '';
            if (! isset($template['sections'][$section])) {
                Engine::fail('Assign each question to a section in the source-verified paper template.');
            }
            $criteria = collect($rubric)->whereIn('key', $q['criterion_keys']);
            if ((float) $criteria->sum('maximum') !== (float) $template['marks_per_item']) {
                Engine::fail('Question maxima must match the source-verified marks per item.');
            }
            foreach ($criteria as $criterion) {
                if (($constructs[$criterion['construct_id']]['code'] ?? '') !== $template['sections'][$section]['construct_code']) {
                    Engine::fail('Question criteria must map to the construct required for this section.');
                }
            }
            $sections[$section][] = $index + 1;
        }
        foreach ($template['sections'] as $section => $rule) {
            if (count($sections[$section] ?? []) !== $rule['items']) {
                Engine::fail('Section item counts do not match the verified structure.');
            }
        }

        return $template + ['key' => $key, 'source' => PolicyCatalog::source($template['source_id'], $template['source_pages']), 'question_sections' => $sections];
    }

    public static function score(array $rubric, array $questions, ?array $template, array $scores, array $selected): array
    {
        if (! $template) {
            return Engine::score($rubric, $scores);
        }
        if (count($selected) !== count(array_unique($selected))) {
            Engine::fail('Select each attempted question only once.');
        }
        $selected = array_map('intval', $selected);
        if (array_diff($selected, range(1, count($questions)))) {
            Engine::fail('An attempted question is outside this paper.');
        }
        $keys = [];
        foreach ($template['sections'] as $section => $rule) {
            $attempted = array_intersect($selected, $template['question_sections'][$section]);
            if (count($attempted) !== $rule['attempt']) {
                Engine::fail('Select exactly the permitted number of attempted questions in every section. Extra answers are not automatically scored.');
            }
            foreach ($attempted as $number) {
                $keys = array_merge($keys, $questions[$number - 1]['criterion_keys']);
            }
        }
        $criteria = collect($rubric)->whereIn('key', $keys)->values()->all();

        return Engine::score($criteria, $scores);
    }
}
