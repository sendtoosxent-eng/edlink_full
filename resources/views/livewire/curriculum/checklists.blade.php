<section class="space-y-4 rounded-2xl border bg-white p-5">
    <h2 class="font-bold">Official observation checklists and readiness</h2>
    <p class="text-xs text-slate-600">Choose a learner and term. Reviewed templates retain their document version, cohort applicability and indicator counts. N/A is distinct from an assessed indicator that was not observed.</p>
    <label class="block text-xs font-semibold">Learner<select wire:model.live="studentId" class="mt-1 w-full"><option value="">Choose learner</option>@foreach($students as $s)<option value="{{ $s->id }}">{{ $s->name }} · {{ $s->admission_no }}</option>@endforeach</select></label>
    @if($assess)
    <form wire:submit="recordChecklist" class="space-y-3">
        <label class="block text-xs font-semibold">Reviewed template<select wire:model.live="checklistKey" class="mt-1 w-full"><option value="">Choose template</option>@foreach(\App\Services\Curriculum\Checklists::templates() as $key=>$template)<option value="{{ $key }}">{{ $template['title'] }}</option>@endforeach</select></label>
        <label class="block text-xs font-semibold">Subject (subject checklist only)<select wire:model="checklistSubjectId" class="mt-1 w-full"><option value="">Integrated project</option>@foreach($subjects as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
        @if($checklistKey && isset(config('curriculum-checklists')[$checklistKey]))
            @php($checklistTemplate = config('curriculum-checklists')[$checklistKey])
            <p class="text-xs text-slate-500">{{ $checklistTemplate['source']['title'] }} · {{ $checklistTemplate['source']['document_version'] }}</p>
            @foreach($checklistTemplate['indicators'] as $indicator)
                <label class="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-xs"><span><b>{{ $indicator['group'] }}</b> · {{ $indicator['label'] }}</span><select wire:model="checklistObservations.{{ $indicator['key'] }}"><option value="na">N/A — not assessed</option><option value="yes">Observed</option><option value="no">Assessed, not observed</option></select></label>
            @endforeach
            <label class="block text-xs font-semibold">Evidence / portfolio reference<textarea wire:model="checklistReference" class="mt-1 w-full" required></textarea></label>
            <button class="rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold">Save checklist for independent review</button>
        @endif
    </form>
    @endif
    @foreach($checklistRecords as $record)<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-xs"><div><b>{{ $record->template_snapshot['title'] }}</b> · {{ $record->status }}@foreach($record->counts as $group=>$counts)<p>{{ $group }} · {{ $counts['observed'] }} observed · {{ $counts['not_observed'] }} not observed · {{ $counts['not_assessed'] }} N/A</p>@endforeach</div>@if($approve && $record->status==='draft' && $record->recorded_by !== $user->id)<button type="button" wire:click="approveChecklist({{ $record->id }})" class="rounded-xl border px-3 py-2 font-bold">Approve checklist</button>@endif</div>@endforeach
    @if($manage && $studentId)
        <form wire:submit="recordPriorEvidence" class="space-y-3 rounded-xl border p-4"><h3 class="text-sm font-bold">Prior-school / prior-S3 evidence</h3><p class="text-xs text-slate-600">Keep the signed school record reference separate from documentary evidence that scores were submitted to UNEB. A second officer verifies these records; no submission is inferred from a local mark.</p>@foreach(['origin_school'=>'Origin school','academic_year'=>'Evidence academic year','school_record_reference'=>'Signed school record reference','uneb_submission_reference'=>'UNEB / AMIS submission reference, when supported by evidence'] as $key=>$label)<label class="block text-xs font-semibold">{{ $label }}<input wire:model="transferForm.{{ $key }}" class="mt-1 w-full" @required($key!=='uneb_submission_reference')></label>@endforeach<button class="rounded-xl border px-4 py-2 text-xs font-bold">Record for verification</button></form>
        @foreach($transferRecords as $record)<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 text-xs"><span>{{ $record->origin_school }} · {{ $record->academic_year }} · {{ $record->verified_at ? 'Verified' : 'Pending independent verification' }} · {{ $record->uneb_submission_reference ? 'Submission reference recorded' : 'No external submission reference' }}</span>@if(!$record->verified_at && $record->recorded_by!==$user->id)<button type="button" wire:click="verifyPriorEvidence({{ $record->id }})" class="rounded-xl border px-3 py-2 font-bold">Verify evidence</button>@endif</div>@endforeach
    @endif
    @if($readiness)<div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs"><h3 class="font-bold">Readiness: {{ str_replace('_',' ',$readiness['status']) }}</h3><p class="mt-2">{{ $readiness['notice'] }}</p>@foreach($readiness['issues'] as $issue)<p class="mt-2">• {{ $issue }}</p>@endforeach</div>@endif
</section>
