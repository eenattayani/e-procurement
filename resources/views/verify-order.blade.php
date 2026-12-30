@inject('settings', 'App\Support\Settings\Settings')
@php
    [$heading, $message, $tone] = match ($state) {
        'valid' => [__('Dokumen sah'), __('Nomor, versi, vendor, dan total di bawah harus sama dengan dokumen yang Anda pegang.'), 'border-green-600 bg-green-50 text-green-900'],
        'superseded' => [__('Versi lama'), __('Dokumen ini sudah digantikan versi :version. Minta versi terbaru kepada penerbitnya.', ['version' => $latest]), 'border-amber-600 bg-amber-50 text-amber-900'],
        'revising' => [__('Sedang direvisi'), __('PO ini sah saat diterbitkan, tetapi sedang direvisi. Tunggu versi barunya.'), 'border-amber-600 bg-amber-50 text-amber-900'],
        'cancelled' => [__('PO dibatalkan'), __('PO ini tidak berlaku lagi.'), 'border-red-600 bg-red-50 text-red-900'],
        default => [__('Dokumen tidak ditemukan'), __('Kode ini tidak cocok dengan PO mana pun yang sudah disetujui.'), 'border-red-600 bg-red-50 text-red-900'],
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} - {{ $settings->string('identity.company_name') }}</title>
    @vite('resources/css/app.css')
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 p-6 text-gray-900">
    <main class="w-full max-w-md rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
        <p class="text-gray-600">{{ $settings->string('identity.company_name') }}</p>
        <h1 class="mt-1 text-2xl font-semibold">{{ __('Verifikasi Purchase Order') }}</h1>
        <div class="mt-6 rounded-lg border-l-4 p-4 {{ $tone }}" role="status">
            <p class="font-semibold">{{ $heading }}</p>
            <p class="mt-1 text-sm">{{ $message }}</p>
        </div>
        @if ($details !== [])
            <dl class="mt-6 divide-y divide-gray-200">
                @foreach ($details as $label => $value)
                    <div class="flex justify-between gap-4 py-3">
                        <dt class="text-gray-600">{{ $label }}</dt>
                        <dd class="text-right font-medium">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </main>
</body>
</html>
