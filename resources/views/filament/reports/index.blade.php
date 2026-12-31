<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($reports as $report)
            <a href="{{ \App\Filament\Admin\Pages\ViewReport::getUrl(['report' => $report->key()]) }}"
               class="flex flex-col gap-2 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 transition hover:ring-primary-600 focus-visible:outline-2 focus-visible:outline-primary-600 dark:bg-gray-900 dark:ring-white/10 dark:hover:ring-primary-500">
                <span class="font-semibold text-gray-950 dark:text-white">{{ $report->label() }}</span>
                <span class="text-sm text-gray-600 dark:text-gray-400">{{ $report->description() }}</span>
            </a>
        @endforeach
    </div>
</x-filament-panels::page>
