<?php

use Illuminate\Support\Facades\Schedule;

// Jadwal milik modul opsional wajib memakai ->whenModuleEnabled(Module::...).
Schedule::command('auth:clear-resets users')->daily();
Schedule::command('auth:clear-resets vendor_users')->daily();
// 00.30 UTC adalah 07.30 WIB.
Schedule::command('vendors:remind-documents')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=720')->daily();
