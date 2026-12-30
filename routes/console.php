<?php

use Illuminate\Support\Facades\Schedule;

// Jadwal milik modul opsional wajib memakai ->whenModuleEnabled(Module::...).
Schedule::command('auth:clear-resets users')->daily();
Schedule::command('auth:clear-resets vendor_users')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();
