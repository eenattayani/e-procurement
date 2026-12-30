@inject('settings', 'App\Support\Settings\Settings')
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:24px;background:#f3f4f6;font-family:Arial,sans-serif;color:#111827;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:32px;">
        <p style="margin:0 0 24px;font-weight:bold;font-size:18px;">{{ $settings->string('identity.product_name') }}</p>
        <div style="font-size:15px;line-height:1.6;">{!! nl2br(e($body)) !!}</div>
        @if ($actionUrl)
            <p style="margin:28px 0;">
                <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 20px;border-radius:6px;background:{{ $settings->string('identity.primary_color') }};color:#ffffff;text-decoration:none;font-weight:bold;">{{ $actionLabel }}</a>
            </p>
            <p style="font-size:12px;color:#6b7280;word-break:break-all;">{{ __('Bila tombol tidak berfungsi, salin tautan ini:') }} {{ $actionUrl }}</p>
        @endif
        <p style="margin:32px 0 0;padding-top:16px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">{{ $settings->string('identity.company_name') }}</p>
    </div>
</body>
</html>
