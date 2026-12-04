<div class="space-y-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4">
    <h3 class="text-sm font-bold">Learning-outcome achievement</h3>
    <p class="text-xs text-indigo-900">Record the demonstrated achievement separately from examination marks. Leave unassessed outcomes blank. Competency scores use the mean of the mapped learning-outcome scores.</p>
    @foreach($selectedOutcomes as $outcome)
        <label class="block text-xs font-semibold">{{ $outcome->code }} · {{ $outcome->outcome }}
            <input type="number" min="0" max="3" step="0.0001" wire:model="outcomeScores.{{ $outcome->id }}" class="mt-1 w-full" placeholder="Not assessed">
        </label>
    @endforeach
    <label class="block text-xs font-semibold">Generic skills observed<textarea wire:model="genericSkills" maxlength="5000" class="mt-1 w-full"></textarea></label>
    <label class="block text-xs font-semibold">Values demonstrated<textarea wire:model="valuesComment" maxlength="5000" class="mt-1 w-full"></textarea></label>
</div>
