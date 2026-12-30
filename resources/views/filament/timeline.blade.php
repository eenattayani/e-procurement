@if ($entries === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Belum ada riwayat.') }}</p>
@else
    <ol class="ms-2 border-s border-gray-200 dark:border-white/10">
        @foreach ($entries as $entry)
            <li class="relative pb-5 ps-6 last:pb-0">
                <span class="absolute -start-1.5 top-1.5 h-3 w-3 rounded-full bg-primary-600"></span>
                <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $entry['label'] }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $entry['time'] }} &middot; {{ $entry['actor'] }}</p>
                @if (filled($entry['note']))
                    <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $entry['note'] }}</p>
                @endif
            </li>
        @endforeach
    </ol>
@endif
