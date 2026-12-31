<?php

namespace App\Support\Settings;

use Illuminate\Support\Facades\Config;

/** Menerapkan SMTP dari pengaturan. Bila server SMTP kosong, konfigurasi .env dipakai. */
class MailSettings
{
    public function __construct(private readonly Settings $settings) {}

    public function apply(): void
    {
        // Email instalasi peragaan tidak pernah keluar, apa pun isi .env dan pengaturannya (PRD 7).
        if (config('demo.enabled')) {
            Config::set('mail.default', 'array');

            // Pesan yang tertahan di memori worker dibuang di setiap job.
            if (app()->resolved('mail.manager')) {
                app('mail.manager')->purge('array');
            }

            return;
        }

        if (app()->runningUnitTests() && ! Config::get('mail.apply_settings_in_tests', false)) {
            return;
        }

        $host = $this->settings->string('mail.host');

        if ($host === '') {
            return;
        }

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', [
            ...(array) Config::get('mail.mailers.smtp', []),
            'transport' => 'smtp',
            'scheme' => $this->settings->string('mail.scheme'),
            'host' => $host,
            'port' => $this->settings->integer('mail.port'),
            'username' => $this->settings->get('mail.username'),
            'password' => $this->settings->get('mail.password'),
        ]);
        Config::set('mail.from.name', $this->settings->string('identity.product_name'));

        if (filled($this->settings->get('mail.from_address'))) {
            Config::set('mail.from.address', $this->settings->string('mail.from_address'));
        }

        // Koneksi lama dibuang agar worker memakai konfigurasi baru.
        if (app()->resolved('mail.manager')) {
            app('mail.manager')->purge('smtp');
        }
    }
}
