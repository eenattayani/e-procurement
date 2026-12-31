<?php

use App\Support\Demo\DemoMode;
use App\Support\Modules\Module;
use Illuminate\Support\Facades\Schedule;

// Jadwal milik modul opsional wajib memakai ->whenModuleEnabled(Module::...).
Schedule::command('auth:clear-resets users')->daily();
Schedule::command('auth:clear-resets vendor_users')->daily();
// Jam ditulis dalam UTC. 00.30 UTC adalah 07.30 WIB, dan 17.05 UTC adalah 00.05 WIB.
Schedule::command('vendors:remind-documents')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('vendors:update-blacklists')->dailyAt('17:05')->withoutOverlapping();
Schedule::command('sourcing:close-due')->everyMinute()->withoutOverlapping(5);
Schedule::command('tenders:complete-due')->everyTenMinutes()->withoutOverlapping(10)->whenModuleEnabled(Module::Tendering);
Schedule::command('contracts:expire')->dailyAt('17:05')->withoutOverlapping()->whenModuleEnabled(Module::Contract);
Schedule::command('contracts:remind')->dailyAt('00:30')->withoutOverlapping()->whenModuleEnabled(Module::Contract);
Schedule::command('approvals:remind')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('budget:reconcile')->dailyAt('18:00')->withoutOverlapping();
Schedule::command('reports:prune-exports')->dailyAt('18:30')->withoutOverlapping();
// Reset yang gagal membiarkan aplikasi dalam pemeliharaan, jadi jadwal berikutnya harus tetap berjalan.
Schedule::command('demo:reset --force')->dailyAt(DemoMode::RESET_AT)->withoutOverlapping()->evenInMaintenanceMode()->when(fn (): bool => app(DemoMode::class)->isEnabled());
// 02.00 UTC adalah 09.00 WIB, saat administrator dapat menindaklanjuti. Instalasi lokal dan peragaan tidak dibackup.
Schedule::command('backup:check')->dailyAt('02:00')->environments('production')->when(fn (): bool => ! app(DemoMode::class)->isEnabled());
Schedule::command('queue:prune-failed --hours=720')->daily();
// Token kedaluwarsa tetap terlihat 30 hari agar pemiliknya tahu mengapa integrasinya berhenti.
Schedule::command('sanctum:prune-expired --hours=720')->daily();
