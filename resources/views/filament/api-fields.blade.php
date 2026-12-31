@if ($title)
    <h4 class="text-sm font-semibold">{{ $title }}</h4>
@endif
<div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
        <thead class="text-gray-600 dark:text-gray-400">
            <tr>
                <th class="py-1 pe-4 font-medium">{{ __('Nama') }}</th>
                <th class="py-1 pe-4 font-medium">{{ __('Jenis') }}</th>
                <th class="py-1 font-medium">{{ __('Keterangan') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($rows as $row)
                <tr>
                    <td class="py-1 pe-4 align-top font-mono text-xs">{{ $row['name'] }}@if ($row['required'])<span class="text-danger-600" title="{{ __('Selalu ada atau wajib diisi') }}">*</span>@endif</td>
                    <td class="py-1 pe-4 align-top text-xs whitespace-nowrap">{{ $row['type'] }}</td>
                    <td class="py-1 align-top">{{ $row['description'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
