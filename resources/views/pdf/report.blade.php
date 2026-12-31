<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .head { border-bottom: 2px solid {{ $color }}; margin-bottom: 8px; }
        .head td { padding-bottom: 8px; }
        .company { font-size: 12px; font-weight: bold; }
        .title { font-size: 14px; font-weight: bold; color: {{ $color }}; text-align: right; }
        .facts { margin-bottom: 8px; }
        .facts span { color: #6b7280; }
        .rows th { background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 4px 3px; }
        .rows td { border-bottom: 1px solid #e5e7eb; padding: 3px; }
        .rows tr { page-break-inside: avoid; }
        .rows .number { text-align: right; white-space: nowrap; }
        .rows .total td { font-weight: bold; border-top: 1px solid #9ca3af; }
        .foot { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 7px; color: #6b7280; }
        .page:after { content: counter(page); }
    </style>
</head>
<body>
    <div class="foot">{{ $title }} - {{ __('Halaman') }} <span class="page"></span></div>
    <table class="head">
        <tr>
            <td style="width: 60%;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" style="max-height: 36px; max-width: 160px; margin-bottom: 4px;"><br>
                @endif
                <span class="company">{{ $company['name'] }}</span><br>
                {!! nl2br(e($company['address'])) !!}
            </td>
            <td class="title">{{ $title }}</td>
        </tr>
    </table>

    <div class="facts">
        @foreach (array_slice($facts, 1) + $averages as $label => $value)
            <span>{{ $label }}:</span> {{ $value }}@if (! $loop->last) &nbsp;|&nbsp; @endif
        @endforeach
    </div>

    @if ($rows === [])
        <p>{{ __('Tidak ada data untuk saringan ini.') }}</p>
    @else
        <table class="rows">
            <thead><tr>@foreach ($columns as $column)<th @class(['number' => $column->type->isNumeric()])>{{ $column->label }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>@foreach ($row as $index => $cell)<td @class(['number' => $columns[$index]->type->isNumeric()])>{{ $cell }}</td>@endforeach</tr>
                @endforeach
                @if (array_filter($totals, fn ($total) => $total !== null) !== [])
                    <tr class="total">@foreach ($totals as $index => $total)<td @class(['number' => $index > 0])>{{ $index === 0 ? __('Total') : $total }}</td>@endforeach</tr>
                @endif
            </tbody>
        </table>
    @endif
</body>
</html>
