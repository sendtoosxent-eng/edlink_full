@if($selected->policy_snapshot['paper_template'] ?? null)
    <div class="space-y-2 rounded-xl border bg-indigo-50 p-3"><h3 class="text-xs font-bold">Attempted questions</h3><p class="text-xs">{{ $selected->policy_snapshot['paper_template']['instructions'] }} Record only selected answers; omitted optional questions are not zero marks.</p>
        @foreach($selected->questions as $index=>$question)<label class="mr-3 inline-flex items-center gap-2 text-xs"><input type="checkbox" value="{{ $index+1 }}" wire:model.live="selectedQuestions">Section {{ $question['section'] }} · Question {{ $index+1 }}</label>@endforeach
    </div>
@endif
