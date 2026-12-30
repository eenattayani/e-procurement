<?php

return [
    'events' => [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'user' => ['roles_changed' => 'Peran pengguna diubah', 'initial_admin_created' => 'Admin pertama dibuat'],
        'role' => ['created' => 'Peran dibuat', 'updated' => 'Peran diubah', 'deleted' => 'Peran dihapus'],
        'settings' => ['updated' => 'Pengaturan diubah'],
        'custom_fields' => ['updated' => 'Field tambahan diubah'],
        'file' => ['uploaded' => 'Berkas diunggah', 'downloaded' => 'Berkas diunduh'],
        'mfa' => ['enabled' => '2FA diaktifkan', 'disabled' => '2FA dimatikan', 'recovery_codes_changed' => 'Kode pemulihan 2FA diubah'],
        'password' => ['changed' => 'Kata sandi diubah', 'reset' => 'Kata sandi direset lewat email'],
    ],
    'subjects' => [
        'user' => 'Pengguna',
        'role' => 'Peran',
        'permission' => 'Izin',
        'division' => 'Divisi',
        'vendor' => 'Vendor',
        'vendor_user' => 'Akun vendor',
        'setting' => 'Pengaturan',
        'module_state' => 'Modul',
        'custom_field_definition' => 'Field tambahan',
        'document_number_format' => 'Format nomor',
        'document_template' => 'Template',
        'private_file' => 'Berkas',
    ],
];
