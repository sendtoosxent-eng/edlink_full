@if(auth()->user()->school?->school_type === 'secondary')
    @if(in_array(auth()->user()->role,['student','parent'],true) || \App\Services\Curriculum\Access::allows(auth()->user(),'view') || \App\Services\Curriculum\Access::allows(auth()->user(),'manage'))
        <a href="{{ route('curriculum.index') }}" wire:navigate title="Secondary curriculum" class="nav-link {{ request()->routeIs('curriculum.*') ? 'active' : '' }} flex items-center space-x-3 rounded-lg px-3 py-2.5" :class="$store.ui.collapsed && 'justify-center space-x-0'">
            <x-heroicon-o-academic-cap class="h-5 w-5 shrink-0" /><span x-show="!$store.ui.collapsed" x-cloak>Secondary curriculum</span>
        </a>
    @endif
@endif
