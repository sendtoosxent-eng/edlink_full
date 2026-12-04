<?php

namespace App\Http\Controllers;

use App\Models\Curriculum\Assessment;
use App\Models\Curriculum\Evidence;
use App\Models\Student;
use App\Models\Term;
use App\Services\Curriculum\Access;
use App\Services\Curriculum\Reports;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class CurriculumController extends Controller
{
    public function report(Student $student, Term $term)
    {
        $validated = request()->validate(['review' => 'nullable|integer|min:1']);
        $data = app(Reports::class)->learner($student, $term, isset($validated['review']) ? (int) $validated['review'] : null);

        return Pdf::loadView('curriculum.report', $data)->setPaper('a4')->download('School-progress-'.$student->id.'-'.$term->id.'.pdf');
    }

    public function paper(Assessment $assessment)
    {
        Access::assessment($assessment, 'assess');

        return Pdf::loadView('curriculum.paper', ['assessment' => $assessment, 'school' => Access::actor()->school, 'withRubric' => false])->setPaper('a4')->download('Question-paper-'.$assessment->id.'.pdf');
    }

    public function rubric(Assessment $assessment)
    {
        Access::assessment($assessment, 'assess');

        return Pdf::loadView('curriculum.paper', ['assessment' => $assessment, 'school' => Access::actor()->school, 'withRubric' => true])->setPaper('a4')->download('Marking-rubric-'.$assessment->id.'.pdf');
    }

    public function evidence(Evidence $evidence)
    {
        $user = Access::school($evidence);
        $assessment = Assessment::where('school_id', $user->school_id)->findOrFail($evidence->assessment_id);
        $student = Student::where('school_id', $user->school_id)->findOrFail($evidence->student_id);
        Access::learner($student, $assessment->term_id);
        if (in_array($user->role, ['student', 'parent'], true)) {
            abort_unless($assessment->status === 'published' || ($user->role === 'student' && $evidence->uploaded_by === $user->id), 404);
        } else {
            Access::assessment($assessment, 'view');
        }
        abort_unless(str_starts_with($evidence->path, 'curriculum-evidence/'.$user->school_id.'/') && ! str_contains($evidence->path, '..') && Storage::disk('local')->exists($evidence->path), 404);

        return Storage::disk('local')->download($evidence->path, $evidence->filename, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function export(Assessment $assessment)
    {
        Access::assessment($assessment, 'approve');
        abort_unless(in_array($assessment->status, ['approved', 'published'], true), 422);

        return response()->streamDownload(function () use ($assessment) {
            $students = Student::where('school_id', $assessment->school_id)
                ->whereIn('id', $assessment->roster)->get(['id', 'admission_no', 'name'])->keyBy('id');
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['school_assessment_id', 'student_id', 'admission_number', 'name', 'assessment_type', 'score', 'maximum', 'percentage', 'feedback'], ',', '"', '');
            foreach ($assessment->scores()->whereIn('student_id', $assessment->roster)->cursor() as $score) {
                $student = $students->get($score->student_id);
                abort_unless($student, 404);
                $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/u', (string) $v) ? "'".$v : $v;
                fputcsv($stream, array_map($safe, [$assessment->id, $student->id, $student->admission_no, $student->name, $assessment->kind, $score->total, $score->maximum, $score->percentage, $score->feedback]), ',', '"', '');
            }
            fclose($stream);
        }, 'School-assessment-'.$assessment->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
