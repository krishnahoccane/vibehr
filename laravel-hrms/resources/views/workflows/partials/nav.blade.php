<div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-0">
    <div class="flex flex-wrap items-center gap-1">
        @if(auth()->user()->hasPermission('workflows.inbox'))
            <a href="{{ route('admin.workflows.inbox') }}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ request()->routeIs('admin.workflows.inbox') ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">Inbox</a>
        @endif
        @if(auth()->user()->hasPermission('forms.view'))
            <a href="{{ route('admin.workflows.submit') }}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ request()->routeIs('admin.workflows.submit') ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">Submit</a>
        @endif
        @if(auth()->user()->hasPermission('workflows.status'))
            <a href="{{ route('admin.workflows.status') }}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ request()->routeIs('admin.workflows.status') ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">Status</a>
            <a href="{{ route('admin.workflows.activity') }}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ request()->routeIs('admin.workflows.activity') ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">Activity</a>
        @endif
        @if(auth()->user()->hasPermission('workflows.reports'))
            <a href="{{ route('admin.workflows.reports') }}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap {{ request()->routeIs('admin.workflows.reports') ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">Reports</a>
        @endif
    </div>
    @if(auth()->user()->hasPermission('forms.view'))
        <a href="{{ route('admin.forms.index') }}" class="text-xs font-medium text-blue-700 hover:underline pb-2 whitespace-nowrap">Configure Forms &amp; Steps &rarr;</a>
    @endif
</div>
