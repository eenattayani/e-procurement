<div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
        <thead class="text-gray-600 dark:text-gray-400">
            <tr>
                @foreach ([__('Mulai'), __('Hasil'), __('Ukuran'), __('Lama'), __('Keterangan')] as $heading)
                    <th class="py-2 pe-4 font-medium whitespace-nowrap">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($rows as $row)
                <tr>
                    <td class="py-2 pe-4 whitespace-nowrap">{{ $row['time'] }}</td>
                    <td class="py-2 pe-4"><x-filament::badge class="w-max" :color="$row['state']->color()">{{ $row['state']->label() }}</x-filament::badge></td>
                    <td class="py-2 pe-4 whitespace-nowrap">{{ $row['size'] }}</td>
                    <td class="py-2 pe-4 whitespace-nowrap">{{ $row['duration'] }}</td>
                    <td class="min-w-56 py-2">{{ $row['message'] === '' ? '-' : $row['message'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
