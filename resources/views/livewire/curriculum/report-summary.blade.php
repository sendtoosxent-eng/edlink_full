<section class="space-y-4 rounded-2xl border bg-white p-5">
    <h2 class="font-bold">Report summary</h2>
    <p class="text-xs text-slate-600">Attendance: {{ $report['attendance_present'] }} present/late records of {{ $report['attendance_total'] }} daily records. Competency-based reports do not rank learners.</p>
    @if(count($report['annual']))
        <h3 class="text-sm font-bold">NCDC school end-of-year achievement</h3>
        <div class="overflow-x-auto"><table class="w-full text-left text-xs"><thead><tr><th class="p-2">Subject</th><th class="p-2">Formative /20</th><th class="p-2">Examination /80</th><th class="p-2">Total /100</th><th class="p-2">School achievement</th></tr></thead><tbody>@foreach($report['annual'] as $result)<tr class="border-t"><td class="p-2">{{ collect($report['rows'])->firstWhere('subject_id',$result['subject_id'])['subject'] ?? 'Subject' }}</td><td class="p-2">{{ $result['calculation']['formative'] }}</td><td class="p-2">{{ $result['calculation']['summative'] }}</td><td class="p-2">{{ $result['calculation']['score'] }}</td><td class="p-2"><b>{{ $result['calculation']['achievement']['grade'] }}</b> · {{ $result['calculation']['achievement']['descriptor'] }}</td></tr>@endforeach</tbody></table></div>
    @endif
    @foreach($report['advancedResults'] as $result)
        <article class="rounded-xl border p-4 text-xs"><h3 class="text-sm font-bold">{{ collect($report['rows'])->firstWhere('subject_id',$result['subject_id'])['subject'] ?? 'Subject' }} · Aligned A-Level</h3><p class="mt-2">{{ $result['calculation']['achievement']['grade'] }} · mean construct weight {{ $result['calculation']['score'] ?? 'Incomplete' }}</p>@foreach($result['calculation']['constructs'] as $construct)<p class="mt-2">{{ $construct['title'] }} · {{ $construct['raw_score'] }}/{{ $construct['maximum'] }} · achievement weight {{ $construct['achievement_weight'] ?? 'Review required' }} · {{ $construct['descriptor'] }}</p>@endforeach</article>
    @endforeach
    @foreach($report['checklistReports'] as $checklist)<article class="rounded-xl border p-4 text-xs"><h3 class="font-bold">{{ $checklist['template_snapshot']['title'] }}</h3>@foreach($checklist['counts'] as $group=>$counts)<p class="mt-2">{{ $group }} · {{ $counts['observed'] }} observed · {{ $counts['not_observed'] }} not observed · {{ $counts['not_assessed'] }} not assessed</p>@endforeach</article>@endforeach
    @if($report['reportReview'])
        <div class="rounded-xl bg-slate-50 p-4 text-sm"><h3 class="font-bold">School leadership remarks</h3><p class="mt-2"><b>Class teacher:</b> {{ $report['reportReview']->content['class_teacher'] }}</p><p class="mt-2"><b>Headteacher:</b> {{ $report['reportReview']->content['head_teacher'] }}</p>@if(!empty($report['reportReview']->content['games_clubs']))<p class="mt-2"><b>Games and clubs:</b> {{ $report['reportReview']->content['games_clubs'] }}</p>@endif</div>
    @else
        <p class="text-xs text-slate-500">Leadership report review has not yet been published.</p>
    @endif
</section>
