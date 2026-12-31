<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    <style>
        @page { margin: 32px 40px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111827; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; padding: 0; }
        .head { border-bottom: 2px solid {{ $color }}; margin-bottom: 14px; }
        .head td { padding-bottom: 10px; }
        .company { font-size: 14px; font-weight: bold; }
        .title { font-size: 15px; font-weight: bold; color: {{ $color }}; text-align: right; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .facts td { padding: 2px 0; }
        .facts td:first-child { width: 130px; color: #6b7280; }
        .rows { margin-top: 4px; }
        .rows th { background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 5px; }
        .rows td { border-bottom: 1px solid #e5e7eb; padding: 5px; }
        .rows tr { page-break-inside: avoid; }
        .block { margin-top: 14px; }
        .label { font-weight: bold; margin-bottom: 2px; }
        .foot { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="foot">{{ $title }} - {{ $number }}</div>
    <table class="head">
        <tr>
            <td style="width: 55%;">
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
                <strong>{{ $number }}</strong>
            </td>
        </tr>
    </table>

    <table class="facts">
        @foreach ($facts as $label => $value)
            <tr><td>{{ $label }}</td><td>{!! nl2br(e($value)) !!}</td></tr>
        @endforeach
    </table>

    @foreach ($sections as $section)
        <div class="block">
            <div class="label">{{ $section['heading'] }}</div>
            @isset($section['text'])
                {!! nl2br(e($section['text'])) !!}
            @endisset
            @isset($section['rows'])
                @if ($section['rows'] === [])
                    <span class="muted">{{ __('Tidak ada') }}</span>
                @else
                    <table class="rows">
                        <thead><tr>@foreach ($section['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($section['rows'] as $row)
                                <tr>@foreach ($row as $cell)<td>{!! nl2br(e($cell)) !!}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endisset
        </div>
    @endforeach

    <div class="block">{!! nl2br(e($closing)) !!}</div>

    @isset($signatures)
        <table class="block" style="margin-top: 24px; page-break-inside: avoid;">
            <tr>
                @foreach ($signatures as $label => $name)
                    <td><span class="muted">{{ $label }}</span><br><br><br><br>{{ $name }}</td>
                @endforeach
            </tr>
        </table>
    @endisset
</body>
</html>
