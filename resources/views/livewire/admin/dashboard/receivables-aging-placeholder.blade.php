<section aria-labelledby="receivables-aging-title" class="flex flex-col gap-3" data-widget="receivables-aging-skeleton">
    <h2 id="receivables-aging-title" class="font-heading text-lg font-semibold text-slate-900 dark:text-slate-50">{{ __('admin.dashboard.aging_title') }}</h2>
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach (['0_7', '8_30', 'over_30'] as $bucket)
            <x-card :title="__('admin.dashboard.aging_'.$bucket)">
                <x-skeleton :lines="2" />
            </x-card>
        @endforeach
    </div>
</section>
