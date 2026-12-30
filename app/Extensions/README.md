# Extensions

Kode khusus klien ditempatkan di `app/Extensions/<Klien>` dan didaftarkan lewat `EXTENSION_PROVIDERS` di `.env`.

- Terhubung hanya lewat event domain, interface, atau `SettingsRegistry::register()`.
- Kode inti dilarang merujuk folder ini. Aturan ini dijaga `tests/Arch`.
