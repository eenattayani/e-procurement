@use(App\Filament\Admin\Reports\ReportLink)
<x-filament-widgets::widget>
    @if ($tables !== [])
        <x-filament::section :heading="__('Angka pengadaan')" :description="__('Pilih angka untuk membuka daftar sumbernya.')" collapsible collapsed>
            <div class="grid gap-6 lg:grid-cols-2">
                @foreach ($tables as $title => $series)
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <caption class="pb-2 text-start font-semibold text-gray-950 dark:text-white">{{ $title }}</caption>
                            <thead>
                                <tr class="border-b border-gray-200 text-gray-600 dark:border-white/10 dark:text-gray-400">
                                    <th scope="col" class="py-2 text-start font-medium">{{ __('Periode') }}</th>
                                    @foreach ($series as $column)
                                        <th scope="col" class="py-2 text-end font-medium">{{ $column['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($series[0]['rows'] as $index => $row)
                                    <tr class="border-b border-gray-100 dark:border-white/5">
                                        <th scope="row" class="py-1.5 text-start font-normal text-gray-700 dark:text-gray-300">{{ $row['label'] }}</th>
                                        @foreach ($series as $column)
                                            <td class="py-1.5 text-end tabular-nums">
                                                <a class="text-primary-600 hover:underline dark:text-primary-400" href="{{ ReportLink::report($column['key'], $column['rows'][$index]['filter']) }}">{{ $format($column['rows'][$index]['value']) }}</a>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
