<x-filament-widgets::widget>
    <x-filament::section :heading="__('Perlu ditindak')" compact>
        @if ($tasks === [])
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('Tidak ada pekerjaan yang menunggu Anda.') }}</p>
        @else
            <ul class="grid gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($tasks as $task)
                    <li>
                        <a href="{{ $task['url'] }}" class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-600 dark:hover:bg-white/5">
                            <span class="text-gray-700 dark:text-gray-200">{{ $task['label'] }}</span>
                            <x-filament::badge color="warning">{{ $task['count'] }}</x-filament::badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
