@inject('demo', 'App\Support\Demo\DemoMode')
@if ($demo->isEnabled())
    <div role="status" style="background:#fef3c7;color:#78350f;border-bottom:1px solid #fcd34d;padding:.5rem 1rem;text-align:center;font-size:.8125rem;line-height:1.4;">
        <strong>{{ __('Data Demo') }}</strong> - {{ __('Semua nama, harga, dan dokumen fiktif. Email tidak dikirim. Data dikembalikan seperti semula setiap hari pukul :time.', ['time' => $demo->resetTime()]) }}
    </div>
@endif
