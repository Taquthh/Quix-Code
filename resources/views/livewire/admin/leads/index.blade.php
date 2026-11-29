<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="font-heading text-2xl font-bold text-slate-900 dark:text-slate-50">{{ __('quotations.leads.title') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('quotations.leads.subtitle') }}</p>
        </div>
        <flux:button variant="primary" icon="plus" :href="route('admin.projects.create')" wire:navigate>{{ __('quotations.leads.add') }}</flux:button>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
        @if ($display === 'list')
        <div class="max-w-sm">
            <flux:select wire:model.live="status" :label="__('quotations.leads.filter_status')">
                <flux:select.option value="">{{ __('quotations.leads.all_statuses') }}</flux:select.option>
                @foreach ($statuses as $pipelineStatus)
                    <flux:select.option :value="$pipelineStatus->value">{{ $pipelineStatus->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        @else
            <div></div>
        @endif
        <div class="inline-flex gap-1" role="group" aria-label="{{ __('quotations.leads.view_label') }}">
            <flux:button size="sm" :variant="$display === 'list' ? 'primary' : 'ghost'" wire:click="setDisplay('list')" :aria-pressed="$display === 'list' ? 'true' : 'false'">{{ __('quotations.leads.view_list') }}</flux:button>
            <flux:button size="sm" :variant="$display === 'board' ? 'primary' : 'ghost'" wire:click="setDisplay('board')" :aria-pressed="$display === 'board' ? 'true' : 'false'">{{ __('quotations.leads.view_board') }}</flux:button>
        </div>
    </div>

    <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-800" aria-labelledby="utm-summary-title">
        <h2 id="utm-summary-title" class="font-heading text-sm font-semibold text-slate-900 dark:text-slate-50">{{ __('quotations.leads.utm_title') }}</h2>
        <p class="text-xs text-slate-600 dark:text-slate-400">{{ __('quotations.leads.utm_hint') }}</p>
        @if (collect($utmSummary)->contains(fn ($row) => $row['source'] !== '' || $row['campaign'] !== ''))
            <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($utmSummary as $row)
                    <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-900">
                        <dt class="truncate text-slate-700 dark:text-slate-300">
                            @if ($row['source'] === '' && $row['campaign'] === '')
                                {{ __('quotations.leads.utm_direct') }}
                            @else
                                {{ $row['source'] !== '' ? $row['source'] : '—' }}@if ($row['campaign'] !== '') · {{ $row['campaign'] }}@endif
                            @endif
                        </dt>
                        <dd class="font-semibold tabular-nums text-slate-900 dark:text-slate-50">{{ $row['count'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @else
            <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">{{ __('quotations.leads.utm_none') }}</p>
        @endif
    </section>

    @if ($display === 'board')
        <div class="grid gap-4 lg:grid-cols-3" data-leads-board>
            @foreach ($board as $column)
                <section wire:key="board-{{ $column['status']->value }}" aria-labelledby="board-title-{{ $column['status']->value }}"
                         class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3 dark:border-slate-800 dark:bg-slate-900/40"
                         data-board-column="{{ $column['status']->value }}">
                    <header class="flex items-center justify-between gap-2">
                        <h2 id="board-title-{{ $column['status']->value }}" class="font-heading text-sm font-semibold text-slate-900 dark:text-slate-50">{{ $column['status']->label() }}</h2>
                        <span class="rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $column['total'] }}</span>
                    </header>

                    @forelse ($column['leads'] as $lead)
                        <article wire:key="board-lead-{{ $lead->id }}" class="flex flex-col gap-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-950">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-medium text-slate-900 dark:text-slate-50">{{ $lead->title }}</span>
                                @if ($lead->unread_chats_count > 0)
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200" title="{{ __('quotations.leads.unread') }}">{{ $lead->unread_chats_count }}</span>
                                @endif
                            </div>
                            <span class="text-xs text-slate-600 dark:text-slate-400">{{ $lead->client?->name }}</span>
                            <span class="text-xs text-slate-600 dark:text-slate-400">{{ __('quotations.leads.source') }}: {{ $lead->lead_source ? __('projects.lead_sources.'.$lead->lead_source) : '—' }}</span>
                            <span class="text-xs tabular-nums text-slate-600 dark:text-slate-400">
                                @if ($lead->latestQuotation)
                                    v{{ $lead->latestQuotation->version }} · {{ $lead->latestQuotation->totalMoney()->format() }}
                                @else
                                    {{ __('quotations.leads.no_quotation') }}
                                @endif
                            </span>
                            <div>
                                <flux:button size="sm" :href="route('admin.projects.negotiation', $lead->id)" wire:navigate>{{ __('quotations.open') }}</flux:button>
                            </div>
                        </article>
                    @empty
                        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('quotations.leads.board_empty') }}</p>
                    @endforelse

                    @if ($column['total'] > $column['leads']->count())
                        <p class="text-xs text-slate-600 dark:text-slate-400">{{ __('quotations.leads.board_more', ['shown' => $column['leads']->count(), 'total' => $column['total']]) }}</p>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        <x-table :empty="$leads->isEmpty()" :empty-title="__('quotations.leads.none')" :empty-description="__('quotations.leads.none_hint')">
            <x-slot:head>
                <tr>
                    <th>{{ __('projects.columns.project') }}</th>
                    <th>{{ __('projects.columns.client') }}</th>
                    <th>{{ __('projects.columns.status') }}</th>
                    <th>{{ __('quotations.leads.source') }}</th>
                    <th>{{ __('quotations.leads.latest') }}</th>
                    <th class="text-end">{{ __('quotations.leads.unread') }}</th>
                    <th></th>
                </tr>
            </x-slot:head>

            @foreach ($leads as $lead)
                <tr wire:key="lead-{{ $lead->id }}">
                    <td class="font-medium text-slate-900 dark:text-slate-50">{{ $lead->title }}</td>
                    <td>{{ $lead->client?->name }}</td>
                    <td><x-badge-status :status="$lead->status" /></td>
                    <td>
                        {{ $lead->lead_source ? __('projects.lead_sources.'.$lead->lead_source) : '—' }}
                        @php($utm = (array) $lead->utm)
                        @if (! empty($utm['utm_source']) || ! empty($utm['utm_campaign']))
                            <div class="mt-0.5 text-xs text-slate-600 dark:text-slate-400">
                                {{ collect([$utm['utm_source'] ?? null, $utm['utm_medium'] ?? null, $utm['utm_campaign'] ?? null])->filter()->implode(' · ') }}
                            </div>
                        @endif
                    </td>
                    <td>
                        @if ($lead->latestQuotation)
                            <span class="tabular-nums">v{{ $lead->latestQuotation->version }} · {{ $lead->latestQuotation->totalMoney()->format() }}</span>
                            <x-badge-status class="ms-1" :status="$lead->latestQuotation->status" />
                        @else
                            <span class="text-slate-600 dark:text-slate-400">{{ __('quotations.leads.no_quotation') }}</span>
                        @endif
                    </td>
                    <td class="text-end tabular-nums">{{ $lead->unread_chats_count }}</td>
                    <td class="text-end">
                        <flux:button size="sm" :href="route('admin.projects.negotiation', $lead->id)" wire:navigate>{{ __('quotations.open') }}</flux:button>
                    </td>
                </tr>
            @endforeach
        </x-table>

        {{ $leads->links() }}
    @endif
</div>
