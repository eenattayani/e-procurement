@php
    use App\Support\Money\Money;
    use App\Support\Money\Quantity;
    use Illuminate\Support\Facades\Date;

    $money = fn (string $amount): string => Money::of($amount)->format();
    $vendor = $order['vendor'];
    $additions = array_filter($order['taxes'], fn (array $tax): bool => $tax['kind'] === 'addition');
    $withholdings = array_filter($order['taxes'], fn (array $tax): bool => $tax['kind'] === 'withholding');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $order['number'] }}</title>
    <style>
        @page { margin: 32px 40px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111827; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .head { border-bottom: 2px solid {{ $color }}; margin-bottom: 14px; }
        .head td { padding-bottom: 10px; }
        .company { font-size: 14px; font-weight: bold; }
        .title { font-size: 16px; font-weight: bold; color: {{ $color }}; text-align: right; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .items { margin-top: 14px; }
        .items th { background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 6px; }
        .items td { border-bottom: 1px solid #e5e7eb; padding: 6px; }
        .items th.right, .items td.right { text-align: right; white-space: nowrap; }
        .items tr { page-break-inside: avoid; }
        .totals { width: 55%; margin: 8px 0 0 45%; page-break-inside: avoid; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { border-top: 1px solid #111827; font-weight: bold; font-size: 12px; }
        .block { margin-top: 14px; page-break-inside: avoid; }
        .label { font-weight: bold; margin-bottom: 2px; }
        .draft { position: fixed; top: 320px; left: 90px; font-size: 110px; color: #e5e7eb; transform: rotate(-30deg); z-index: -1; }
        .foot { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="foot">{{ $order['number'] }} - {{ __('versi :version', ['version' => $order['version']]) }}</div>
    @if ($url === null)
        <div class="draft">{{ __('DRAFT') }}</div>
    @endif

    <table class="head">
        <tr>
            <td style="width: 60%;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" style="max-height: 48px; max-width: 180px; margin-bottom: 6px;"><br>
                @endif
                <span class="company">{{ $company['name'] }}</span><br>
                {!! nl2br(e($company['address'])) !!}
                @if ($company['letterhead'] !== '')
                    <br><span class="muted">{!! nl2br(e($company['letterhead'])) !!}</span>
                @endif
            </td>
            <td class="right">
                <div class="title">{{ $title }}</div>
                <strong>{{ $order['number'] }}</strong><br>
                {{ __('Versi :version', ['version' => $order['version']]) }}<br>
                {{ $approvedOn === null ? __('Belum disetujui') : __('Tanggal :date', ['date' => $approvedOn]) }}
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <td style="width: 50%; padding-right: 16px;">
                <div class="label">{{ __('Kepada') }}</div>
                {{ $vendor['name'] }}<br>
                {{ $vendor['address'] }}<br>
                {{ implode(', ', array_filter([$vendor['city'], $vendor['province'], $vendor['postal_code']])) }}
                @if ($vendor['npwp'])
                    <br>{{ __('NPWP') }} {{ $vendor['npwp'] }}
                @endif
                @if ($vendor['phone'])
                    <br>{{ __('Telepon') }} {{ $vendor['phone'] }}
                @endif
            </td>
            <td>
                <div class="label">{{ __('Pengiriman') }}</div>
                {!! nl2br(e($order['delivery_address'] ?? '-')) !!}<br>
                {{ __('Jadwal kirim') }}: {{ $order['delivery_at'] === null ? '-' : Date::parse($order['delivery_at'])->format('d/m/Y') }}<br>
                @if ($order['contract'] ?? null)
                    {{ __('Kontrak') }}: {{ $order['contract'] }}<br>
                @endif
                {{ __('Syarat bayar') }}: {{ $order['payment_term'] ?? '-' }}<br>
                {{ __('Referensi PR') }}: {{ implode(', ', $order['requisitions']) }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 18px;">{{ __('No') }}</th>
                <th>{{ __('Barang/jasa') }}</th>
                <th class="right">{{ __('Jumlah') }}</th>
                <th class="right">{{ __('Harga satuan') }}</th>
                <th class="right">{{ __('Diskon') }}</th>
                <th class="right">{{ __('Jumlah harga') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order['items'] as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        {{ $item['description'] }}
                        @if ($item['specification'])
                            <br><span class="muted">{!! nl2br(e($item['specification'])) !!}</span>
                        @endif
                    </td>
                    <td class="right">{{ Quantity::format($item['quantity']) }} {{ $item['unit'] }}</td>
                    <td class="right">{{ $money($item['unit_price']) }}</td>
                    <td class="right">{{ $money($item['discount']) }}</td>
                    <td class="right">{{ $money($item['line_total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('Subtotal') }}</td><td class="right">{{ $money($order['subtotal']) }}</td></tr>
        <tr><td>{{ __('Diskon') }}</td><td class="right">{{ $money($order['discount']) }}</td></tr>
        <tr><td>{{ __('Sebelum pajak') }}</td><td class="right">{{ $money($order['tax_base']) }}</td></tr>
        @foreach ($additions as $tax)
            <tr><td>{{ $tax['name'] }} ({{ Quantity::format($tax['rate']) }}%{{ ($tax['base_factor'] ?? null) === null ? '' : __(' dari :factor DPP', ['factor' => $tax['base_factor']]) }})</td><td class="right">{{ $money($tax['amount']) }}</td></tr>
        @endforeach
        <tr class="grand"><td>{{ __('Total') }}</td><td class="right">{{ $money($order['total']) }}</td></tr>
        @foreach ($withholdings as $tax)
            <tr class="muted"><td>{{ __(':name dipotong saat pembayaran', ['name' => $tax['name']]) }}</td><td class="right">{{ $money($tax['amount']) }}</td></tr>
        @endforeach
    </table>

    @if ($order['note'])
        <div class="block"><div class="label">{{ __('Catatan') }}</div>{!! nl2br(e($order['note'])) !!}</div>
    @endif

    <div class="block"><div class="label">{{ __('Ketentuan') }}</div>{!! nl2br(e($closing)) !!}</div>

    @if ($url !== null)
        <table class="block">
            <tr>
                <td style="width: 96px;"><img src="{{ $qr }}" alt="" style="width: 84px; height: 84px;"></td>
                <td>
                    <div class="label">{{ __('Disetujui secara elektronik') }}</div>
                    @foreach ($order['approvers'] as $approver)
                        {{ $approver['name'] }}, {{ Date::parse($approver['time'])->timezone($timezone)->format('d/m/Y H:i') }}<br>
                    @endforeach
                    <span class="muted">{{ __('Pindai kode QR untuk memeriksa keaslian dan versi terbaru dokumen ini.') }}</span>
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
