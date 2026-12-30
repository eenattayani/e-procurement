@use('App\Support\Money\Quantity')
@use('App\Support\Money\Money')
@php($scores = fn ($result) => $result->rank === null
    ? __('Gugur :stage', ['stage' => $result->administrative_passed ? __('teknis') : __('administrasi')])
    : __('Peringkat :rank, nilai :score', ['rank' => $result->rank, 'score' => Quantity::score((string) $result->final_score)]))

<div class="overflow-x-auto">
    <table class="w-full min-w-max text-sm">
        <thead>
            <tr class="border-b border-gray-200 text-start align-bottom dark:border-white/10">
                <th scope="col" class="p-2 text-start font-medium">{{ __('Item') }}</th>
                @foreach ($offers as $offer)
                    <th scope="col" class="p-2 text-end font-medium">{{ $offer['vendor'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($rows as $row)
                <tr class="align-top">
                    <th scope="row" class="max-w-xs p-2 text-start font-normal">{{ $row['description'] }}<br><span class="text-xs text-gray-500 dark:text-gray-400">{{ $row['quantity'] }}</span></th>
                    @foreach ($offers as $offer)
                        @php($cell = $row['cells'][$offer['participant_id']])
                        <td class="p-2 text-end">
                            @if ($cell === null)
                                <span class="text-gray-500 dark:text-gray-400">{{ $offer['is_price_open'] ? __('Tidak menawar') : __('Tersegel') }}</span>
                            @else
                                <span @class(['font-semibold text-success-700 dark:text-success-400' => $cell['is_lowest']])>{{ $cell['total']->format() }}</span>
                                @if ($cell['is_lowest'])
                                    <span class="text-xs text-success-700 dark:text-success-400">({{ __('terendah') }})</span>
                                @endif
                                <br><span class="text-xs text-gray-500 dark:text-gray-400">{{ __(':price per satuan', ['price' => $cell['unit_price']->format()]) }}@if ($cell['discount']->compare(Money::zero()) > 0), {{ __('diskon :amount', ['amount' => $cell['discount']->format()]) }}@endif</span>
                                @if (filled($cell['note']))
                                    <br><span class="text-xs text-gray-500 dark:text-gray-400">{{ $cell['note'] }}</span>
                                @endif
                                @if ($isLocked && $isPerItem && isset($row['results'][$offer['participant_id']]))
                                    <br><span class="text-xs font-medium">{{ $scores($row['results'][$offer['participant_id']]) }}</span>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="font-semibold">
                <th scope="row" class="p-2 text-start">{{ __('Total sebelum pajak') }}</th>
                @foreach ($offers as $offer)
                    <td class="p-2 text-end">
                        {{ $offer['is_price_open'] ? $offer['total']->format() : __('Tersegel') }}
                        @if ($offer['is_negotiated'])
                            <br><span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ __('awal :amount', ['amount' => $offer['initial_total']->format()]) }}</span>
                        @endif
                    </td>
                @endforeach
            </tr>
            @foreach ([__('Waktu kirim') => 'delivery_days', __('Berlaku sampai') => 'valid_until', __('Catatan') => 'note'] as $label => $key)
                <tr>
                    <th scope="row" class="p-2 text-start font-normal text-gray-500 dark:text-gray-400">{{ $label }}</th>
                    @foreach ($offers as $offer)
                        <td class="max-w-xs whitespace-pre-line p-2 text-end">{{ blank($offer[$key]) ? '-' : ($key === 'delivery_days' ? __(':days hari', ['days' => $offer[$key]]) : $offer[$key]) }}</td>
                    @endforeach
                </tr>
            @endforeach
            <tr>
                <th scope="row" class="p-2 text-start font-normal text-gray-500 dark:text-gray-400">{{ __('Dokumen') }}</th>
                @foreach ($offers as $offer)
                    <td class="p-2 text-end">
                        @forelse ($offer['files'] as $file)
                            <a class="block text-primary-600 underline dark:text-primary-400" href="{{ $file['url'] }}" target="_blank">{{ $file['name'] }}</a>
                        @empty
                            -
                        @endforelse
                    </td>
                @endforeach
            </tr>
            @if ($isLocked && ! $isPerItem)
                @if ($isWeighted)
                    @foreach ([__('Nilai teknis') => 'technical_score', __('Nilai harga') => 'price_score'] as $label => $key)
                        <tr>
                            <th scope="row" class="p-2 text-start font-normal text-gray-500 dark:text-gray-400">{{ $label }}</th>
                            @foreach ($offers as $offer)
                                <td class="p-2 text-end">{{ $offer['result']?->{$key} === null ? '-' : Quantity::score((string) $offer['result']->{$key}) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                @endif
                <tr class="font-semibold">
                    <th scope="row" class="p-2 text-start">{{ __('Hasil') }}</th>
                    @foreach ($offers as $offer)
                        <td class="p-2 text-end">{{ $offer['result'] === null ? '-' : $scores($offer['result']) }}</td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>
</div>
