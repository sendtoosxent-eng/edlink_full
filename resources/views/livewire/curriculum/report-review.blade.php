@if($approve && $studentId && $termId)
<section class="space-y-4 rounded-2xl border bg-white p-5">
    <h2 class="font-bold">School calculation and report review</h2>
    @if(($report['profile']->framework ?? null) === 'uce_cbc')
    <p class="text-xs text-slate-600">Select the published formative evidence explicitly. The approved school method generates the contribution out of 20; a published annual examination contributes out of 80. This is a school report calculation, not a UNEB submission formula.</p>
    <form wire:submit="calculateAnnual" class="space-y-3">
        <label class="block text-xs font-semibold">Subject<select wire:model="annualSubjectId" class="mt-1 w-full" required><option value="">Choose subject</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select></label>
        <label class="block text-xs font-semibold">Required formative assessments<select multiple wire:model="formativeAssessmentIds" class="mt-1 w-full" required>@foreach($assessments->whereIn('kind',['aoi','ca'])->where('status','published') as $a)<option value="{{ $a->id }}">#{{ $a->id }} · {{ $a->title }} · {{ $a->subject?->name }}</option>@endforeach</select></label>
        <label class="block text-xs font-semibold">Annual examination<select wire:model="summativeAssessmentId" class="mt-1 w-full" required><option value="">Choose examination</option>@foreach($assessments->where('kind','annual_exam')->where('status','published') as $a)<option value="{{ $a->id }}">{{ $a->title }} · {{ $a->subject?->name }}</option>@endforeach</select></label>
        <div class="grid gap-3 md:grid-cols-2">
            <label class="text-xs font-semibold">School-approved aggregation<select wire:model="caMethod" class="mt-1 w-full"><option value="mean_percentage">Mean of assessment percentages</option><option value="sum_scores">Total marks divided by total maxima</option></select></label>
            <label class="text-xs font-semibold">School-approved rounding<select wire:model="caRounding" class="mt-1 w-full"><option value="none">Keep full calculation precision</option><option value="half_up_2">Round formative percentage to 2 decimals (half up)</option></select></label>
            <label class="text-xs font-semibold">School policy / approval reference<input wire:model="caReference" class="mt-1 w-full" required></label>
            <label class="text-xs font-semibold">School policy version<input wire:model="caVersion" class="mt-1 w-full" required></label>
        </div>
        <button class="rounded-xl border px-4 py-2 text-sm font-bold">Calculate and retain trace</button>
    </form>
    @elseif(($report['profile']->framework ?? null) === 'uace_aligned')
    <form wire:submit="calculateAdvanced" class="space-y-3">
        <p class="text-xs text-slate-600">Select the published papers that cover the subject's required constructs. Raw evidence is combined per construct before applying the frozen subject bands and averaging verified achievement weights. Missing constructs and conflicting score ranges require review.</p>
        <label class="block text-xs font-semibold">Subject<select wire:model="annualSubjectId" class="mt-1 w-full" required><option value="">Choose subject</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select></label>
        <label class="block text-xs font-semibold">Required published papers<select multiple wire:model="advancedAssessmentIds" class="mt-1 w-full" required>@foreach($assessments->where('status','published') as $assessment)<option value="{{ $assessment->id }}">{{ $assessment->title }} · {{ $assessment->subject?->name }}</option>@endforeach</select></label>
        <button class="rounded-xl border px-4 py-2 text-sm font-bold">Calculate verified construct result</button>
    </form>
    @endif
    <form wire:submit="draftReport" class="space-y-3 border-t pt-4">
        <label class="block text-xs font-semibold">Reviewed subject calculations to include (one per subject; leave empty for a formative term report)<select multiple wire:model="reportRunIds" class="mt-1 w-full">@foreach($calculationRuns as $run)<option value="{{ $run->id }}">#{{ $run->id }} · {{ $subjects->firstWhere('id',$run->subject_id)?->name }} · {{ $run->calculation['score'] ?? 'Incomplete' }} · {{ $run->calculation['achievement']['grade'] }}</option>@endforeach</select></label>
        @foreach(['class_teacher'=>'Class teacher remarks','head_teacher'=>'Headteacher remarks','games_clubs'=>'Games, clubs and activities'] as $key=>$label)<label class="block text-xs font-semibold">{{ $label }}<textarea wire:model="reportRemarks.{{ $key }}" maxlength="5000" class="mt-1 w-full" @required($key !== 'games_clubs')></textarea></label>@endforeach
        <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Save report for independent publication</button>
    </form>
    @foreach($reportReviews as $review)<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-sm"><span>Report #{{ $review->id }} · {{ $review->context }} · {{ $review->status }}</span>@if($review->status==='published')<a href="{{ route('curriculum.report', ['student'=>$studentId,'term'=>$termId,'review'=>$review->id]) }}" class="text-xs font-bold text-indigo-700 underline">Download this report version</a>@endif@if($publish && $review->status==='draft' && $review->recorded_by !== $user->id)<button type="button" wire:click="publishReport({{ $review->id }})" class="rounded-xl bg-amber-400 px-3 py-2 text-xs font-bold">Publish reviewed report</button>@endif</div>@endforeach
</section>
@endif
