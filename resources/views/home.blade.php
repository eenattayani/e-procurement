@inject('settings', 'App\Support\Settings\Settings')
@php($logo = \App\Http\Controllers\BrandingController::url('logo'))
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $settings->string('identity.product_name') }}</title>
    @if ($favicon = \App\Http\Controllers\BrandingController::url('favicon'))
        <link rel="icon" href="{{ $favicon }}">
    @endif
    @vite('resources/css/app.css')
    <style>:root { --primary: {{ $settings->string('identity.primary_color') }}; }</style>
</head>
<body class="flex min-h-screen flex-col bg-gray-50 text-gray-900">
    @include('demo-banner')
    <main class="m-auto w-[calc(100%-3rem)] max-w-md rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $settings->string('identity.company_name') }}" class="mb-6 h-12">
        @endif
        <h1 class="text-2xl font-semibold">{{ $settings->string('identity.product_name') }}</h1>
        <p class="mt-1 text-gray-600">{{ $settings->string('identity.company_name') }}</p>
        <div class="mt-8 grid gap-3">
            <a href="{{ filament()->getPanel('admin')->getLoginUrl() }}" class="rounded-lg bg-[var(--primary)] px-4 py-3 text-center font-medium text-white">{{ __('Masuk sebagai karyawan') }}</a>
            <a href="{{ filament()->getPanel('vendor')->getLoginUrl() }}" class="rounded-lg border border-gray-300 px-4 py-3 text-center font-medium">{{ __('Masuk sebagai vendor') }}</a>
            @if ($settings->boolean('vendor.registration_open'))
                <a href="{{ filament()->getPanel('vendor')->getRegistrationUrl() }}" class="px-4 py-1 text-center text-sm text-gray-600 underline">{{ __('Daftar sebagai vendor baru') }}</a>
            @endif
        </div>
    </main>
</body>
</html>
