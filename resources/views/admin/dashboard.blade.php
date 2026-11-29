<x-layouts::admin :title="__('admin.nav.command_center')">
    <div class="flex flex-col gap-8">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200/80 pb-6 dark:border-slate-800 sm:flex-row sm:items-end">
            <div class="space-y-2">
                <span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.18em] text-emerald-700 dark:text-emerald-300">
                    <span class="size-1.5 rounded-full bg-emerald-500"></span>
                    {{ auth()->user()->isAdmin() ? __('admin.nav.group_admin') : __('admin.nav.group_work') }}
                </span>
                <h1 class="font-heading text-3xl font-semibold tracking-tight text-slate-950 dark:text-slate-50 sm:text-4xl">{{ __('admin.nav.command_center') }}</h1>
                <p class="text-sm leading-6 text-slate-600 dark:text-slate-400">{{ __('admin.dashboard.greeting', ['name' => auth()->user()->name]) }}</p>
            </div>
            <div class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ now()->translatedFormat('l, j F Y') }}</div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat-card :label="__('admin.dashboard.leads')" :value="$stats['leads']" />
            <x-stat-card :label="__('admin.dashboard.active')" :value="$stats['active']" />
            <x-stat-card :label="__('admin.dashboard.open_tickets')" :value="$stats['open_tickets']" />

            @if ($stats['unpaid'] !== null)
                <x-stat-card :label="__('admin.dashboard.unpaid')"
                             :value="$stats['unpaid'] === [] ? '—' : implode(' · ', $stats['unpaid'])"
                             :hint="__('admin.dashboard.awaiting_verification', ['count' => $stats['awaiting_verification']])" />
            @endif
        </div>

        {{-- Widget piutang: admin saja; dimuat lazy dengan skeleton (T2-11). --}}
        @can('admin')
            @if (config('quix.dashboard.lazy_widgets'))
                <livewire:admin.dashboard.receivables-aging lazy />
            @else
                <livewire:admin.dashboard.receivables-aging />
            @endif
        @endcan

        <div>
            <h2 class="mb-3 font-heading text-lg font-semibold text-slate-900 dark:text-slate-50">{{ __('admin.dashboard.recent_projects') }}</h2>

            <x-table :empty="$recentProjects->isEmpty()" :empty-title="__('admin.dashboard.no_projects')">
                <x-slot:head>
                    <tr>
                        <th>{{ __('admin.dashboard.project') }}</th>
                        <th>{{ __('admin.dashboard.client') }}</th>
                        <th>{{ __('admin.dashboard.status') }}</th>
                        <th class="min-w-40">{{ __('ui.progress') }}</th>
                    </tr>
                </x-slot:head>

                @foreach ($recentProjects as $project)
                    <tr>
                        <td class="font-medium">{{ $project->title }}</td>
                        <td>{{ $project->client?->name }}</td>
                        <td><x-badge-status :status="$project->status" /></td>
                        <td><x-progress-bar :value="$project->progress_percent" size="sm" :show-value="false" /></td>
                    </tr>
                @endforeach
            </x-table>
        </div>
    </div>
</x-layouts::admin>
