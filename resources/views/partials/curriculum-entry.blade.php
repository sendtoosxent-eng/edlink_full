@if(auth()->user()->school?->school_type === 'secondary')
    @if(\App\Services\Curriculum\Access::allows(auth()->user(), 'view') || \App\Services\Curriculum\Access::allows(auth()->user(), 'manage'))
        <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-200 bg-indigo-50 p-4">
            <div><h2 class="text-sm font-bold text-indigo-950">New secondary curriculum</h2><p class="mt-1 text-xs text-indigo-800">Manage competency grading, learning outcomes, examinations, continuous assessment and learner reports for O-Level and A-Level.</p></div>
            <a href="{{ route('curriculum.index', ['tab' => $curriculumTab]) }}" wire:navigate class="rounded-xl bg-indigo-700 px-4 py-2 text-xs font-bold text-white">{{ $curriculumTab === 'profiles' ? 'Curriculum grading & cohorts' : 'Curriculum assessments & examinations' }}</a>
        </section>
    @endif
@endif
