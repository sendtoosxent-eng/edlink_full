<section class="space-y-4 rounded-2xl border border-indigo-200 bg-indigo-50 p-5">
    <h2 class="font-bold">Separate assessment and reporting policies</h2>
    <p class="text-xs text-indigo-950">New curriculum versions freeze these source references. Existing records retain the policy that applied when they were assessed. The 2022 NCDC template is retained as a published school template; confirm its applicability to your cohort.</p>
    @foreach(\App\Services\Curriculum\PolicyCatalog::suite($profileForm['framework']) as $context=>$policy)<article class="rounded-xl border bg-white p-3 text-xs"><b>{{ str($context)->replace('_',' ')->title() }}</b><p class="mt-1">Policy: {{ $policy['key'] }} · implementation {{ $policy['implementation_version'] }}</p>@if(isset($policy['source']))<a href="{{ $policy['source']['url'] }}" target="_blank" rel="noopener noreferrer" class="mt-1 block text-indigo-700 underline">{{ $policy['source']['title'] }} · {{ $policy['source']['document_version'] }} · pp. {{ $policy['source']['pages'] }}</a>@endif</article>@endforeach
    @if($profileForm['framework']==='uce_cbc')
        <h3 class="text-sm font-bold">NCDC school end-of-year template: A*–G</h3>
        <div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead><tr><th class="p-2">Grade</th><th class="p-2">Published score range</th><th class="p-2">Descriptor</th></tr></thead><tbody>@foreach(array_reverse(\App\Services\Curriculum\PolicyCatalog::get('ncdc_annual_2022_v1')['bands']) as $band)<tr class="border-t"><td class="p-2 font-bold">{{ $band['grade'] }}</td><td class="p-2">{{ $band['published_range'] }}</td><td class="p-2">{{ $band['descriptor'] }}</td></tr>@endforeach</tbody></table></div>
        <p class="text-xs">Annual school reporting uses formative /20 plus examination /80. Published interval gaps are flagged for review. National UNEB A–E result records are kept separately. Applicable CBC reports do not rank learners.</p>
    @endif
</section>
