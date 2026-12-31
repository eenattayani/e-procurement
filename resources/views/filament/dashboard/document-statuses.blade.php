@use(App\Filament\Admin\Reports\ReportLink)
<x-filament-widgets::widget>
    @if ($groups !== [])
        <x-filament::section :heading="__('Status dokumen')">
            <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($groups as $group)
                    <div>
                        <a href="{{ ReportLink::metric($group['total']) }}" class="flex items-baseline justify-between border-b border-gray-200 pb-2 text-sm font-semibold text-gray-950 hover:underline dark:border-white/10 dark:text-white">
                            <span>{{ $group['label'] }}</span><span>{{ $group['total']->display() }}</span>
                        </a>
                        <ul class="mt-1">
                            @forelse ($group['statuses'] as $status)
                                <li>
                                    <a href="{{ ReportLink::metric($status) }}" class="flex justify-between gap-3 py-1 text-sm text-gray-700 hover:underline dark:text-gray-300">
                                        <span>{{ $status->label }}</span><span class="tabular-nums">{{ $status->display() }}</span>
                                    </a>
                                </li>
                            @empty
                                <li class="py-1 text-sm text-gray-600 dark:text-gray-400">{{ __('Belum ada.') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
