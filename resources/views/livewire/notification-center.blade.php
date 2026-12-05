<div wire:poll.30s class="space-y-6">
    <header class="relative overflow-hidden rounded-3xl bg-slate-900 p-6 text-white shadow-xl sm:p-8">
        <div class="relative z-10 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-amber-300">Stay informed</p>
                <h1 class="text-2xl font-bold tracking-tight text-amber-300">Notification Center</h1>
                <p class="text-sm text-slate-400 mt-2 leading-relaxed">School announcements and updates intended for your account.</p>
            </div>
            @if($unreadCount)
                <button wire:click="markAllRead" class="rounded-xl bg-amber-400 px-4 py-2.5 text-sm font-bold text-slate-900 transition hover:-translate-y-0.5 hover:bg-amber-300">
                    Mark all as read
                </button>
            @endif
        </div>
        <div class="pointer-events-none absolute -right-14 -top-20 h-64 w-64 rounded-full bg-amber-400/15 blur-3xl"></div>
    </header>

    <div class="flex items-center justify-between px-1">
        <p class="text-sm font-semibold text-slate-600">{{ $notifications->count() }} notifications</p>
        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">{{ $unreadCount }} unread</span>
    </div>

    <section class="space-y-3">
        @forelse($notifications as $notification)
            <article wire:key="notification-{{ $notification->id }}" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md {{ $notification->read_at ? 'border-slate-200' : 'border-amber-300 ring-1 ring-amber-100' }}">
                <div class="flex items-start gap-4">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl font-extrabold {{ $notification->type === 'warning' ? 'bg-amber-100 text-amber-700' : ($notification->type === 'success' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-700') }}">
                        {{ $notification->type === 'warning' ? '!' : ($notification->type === 'success' ? '✓' : 'i') }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h2 class="font-bold text-slate-900">{{ $notification->title }}</h2>
                            <time class="text-xs text-slate-400">{{ \Carbon\Carbon::parse($notification->created_at)->diffForHumans() }}</time>
                        </div>
                        <p class="mt-1 text-sm leading-6 text-slate-600">{{ $notification->message }}</p>
                        @if($notification->category === 'lesson_absence' && in_array(auth()->user()->role, ['admin', 'superadmin', 'academic_admin', 'teacher'], true))
                            <button wire:click="openLessonCoverModal({{ $notification->id }})" class="mt-3 rounded-lg bg-amber-400 px-3 py-2 text-xs font-bold text-slate-900 hover:bg-amber-300">Reassign this lesson</button>
                        @endif
                        @unless($notification->read_at)
                            <button wire:click="markRead({{ $notification->id }})" class="ml-2 mt-3 text-xs font-bold text-amber-700 hover:text-amber-900">Mark as read</button>
                        @endunless
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
                <p class="font-bold text-slate-700">You are all caught up.</p>
                <p class="mt-1 text-sm text-slate-400">New school updates will appear here.</p>
            </div>
        @endforelse
    </section>

    @if($showLessonCoverModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="lesson-cover-title">
            <div class="w-full max-w-lg rounded-3xl bg-white p-6 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-700">One-period cover</p>
                        <h2 id="lesson-cover-title" class="mt-1 text-xl font-black text-slate-900">Reassign this lesson</h2>
                        <p class="mt-1 text-sm text-slate-500">The normal timetable stays unchanged. This teacher will cover only this date and period.</p>
                    </div>
                    <button wire:click="closeLessonCoverModal" type="button" class="rounded-lg px-2 py-1 text-xl text-slate-400 hover:bg-slate-100" aria-label="Close">×</button>
                </div>

                <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm">
                    <p class="font-black text-slate-900">{{ $coverLesson['subject'] ?? 'Lesson' }}</p>
                    <p class="mt-1 text-slate-600">{{ $coverLesson['class_name'] ?? 'Class' }}{{ !empty($coverLesson['stream_name']) ? ' · '.$coverLesson['stream_name'] : '' }}</p>
                    <p class="mt-1 font-bold text-amber-800">{{ $coverLesson['date'] ?? '' }} · {{ $coverLesson['starts_at'] ?? '' }}–{{ $coverLesson['ends_at'] ?? '' }}</p>
                    <p class="mt-1 text-xs text-slate-500">Absent teacher: {{ $coverLesson['original_teacher_name'] ?? '—' }}</p>
                </div>

                <div class="mt-5">
                    <label for="replacementTeacherId" class="text-xs font-bold uppercase tracking-wide text-slate-500">Replacement teacher</label>
                    <select id="replacementTeacherId" wire:model="replacementTeacherId" class="mt-2 w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm font-semibold text-slate-900">
                        <option value="">Choose an available teacher</option>
                        @foreach($replacementTeachers as $teacher)
                            <option value="{{ $teacher['id'] }}">{{ $teacher['name'] }}{{ $teacher['job_title'] ? ' — '.$teacher['job_title'] : '' }}</option>
                        @endforeach
                    </select>
                    @error('replacementTeacherId')<p class="mt-2 text-xs font-bold text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <button wire:click="closeLessonCoverModal" type="button" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700">Cancel</button>
                    <button wire:click="assignLessonCover" type="button" wire:loading.attr="disabled" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-700">Assign temporary cover</button>
                </div>
            </div>
        </div>
    @endif
</div>
