<?php

/**
 * Mengukur waktu setiap halaman daftar, laporan, dan API, serta mencari query berulang (N+1).
 *   DB_DATABASE=eprocurement_test_load php tests/Load/measure.php
 *
 * Setiap halaman dipanggil lewat kernel HTTP seperti permintaan biasa. Panggilan pertama menghangatkan kelas PHP,
 * lalu yang dilaporkan adalah yang terlama dari dua panggilan berikutnya.
 */

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportRegistry;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'app.debug' => false]);

const LIMIT_MS = 2000;
const REPEATS = 5;

if (! str_starts_with(DB::connection()->getDatabaseName(), 'eprocurement_test_')) {
    exit("Bukan database uji kinerja.\n");
}

// Dashboard menampilkan tahun berjalan, jadi waktunya mengikuti data agar isinya tidak kosong.
Date::setTestNow(DB::table('purchase_orders')->max('created_at'));
// Widget dan tabel yang biasanya dimuat menyusul ikut dihitung.
Livewire::withoutLazyLoading();
$kernel = $app->make(Kernel::class);
$token = '';
$queries = [];
DB::listen(function ($event) use (&$queries): void {
    $queries[] = [$event->sql, $event->time];
});

$call = function (string $guard, $user, string $path) use ($kernel, &$queries, &$token): array {
    $queries = [];
    Auth::forgetGuards();
    $request = Request::create($path, 'GET');

    if ($guard === 'api') {
        $request->headers->set('Authorization', "Bearer {$token}");
    } else {
        Auth::guard($guard)->setUser($user->fresh());
    }

    $queries = [];
    $start = hrtime(true);
    $response = $kernel->handle($request);
    $content = $response->getContent();
    $time = intdiv(hrtime(true) - $start, 1_000_000);
    $kernel->terminate($request, $response);

    return [$response->getStatusCode(), $time, strlen((string) $content)];
};

$user = fn (string $name): User => User::query()->where('email', "{$name}@demo.test")->sole();
$reports = array_map(fn (Report $report): string => "reports/{$report->key()}", $app->make(ReportRegistry::class)->visibleTo($user('manager')));
$plan = [
    'manager' => ['', 'plans', 'requisitions', 'sourcing', 'tenders', 'purchase-orders', 'contracts', 'receipts', 'vendors', 'vendor-evaluations', 'approvals', 'reports', ...$reports],
    'officer' => ['', 'purchase-orders', 'requisitions'],
    'finance' => ['', 'budgets', 'invoices', 'payables-aging', 'plan-realization', 'approvals', 'purchase-orders'],
    'requester' => ['', 'requisitions'],
    'management' => ['', 'approvals'],
    'warehouse' => ['', 'receipts'],
    'auditor' => ['audit-trail', 'login-logs', 'purchase-orders'],
    'admin' => ['', 'users', 'items', 'api-tokens', 'divisions'],
];
$calls = [];

foreach ($plan as $name => $paths) {
    foreach ($paths as $path) {
        $calls[] = ['web', $user($name), $name, rtrim("/admin/{$path}", '/')];
    }
}

// Pencarian, urutan, dan halaman terakhir memakai query yang berbeda dari tampilan awal.
$table = fn (string $path, array $query): string => "/admin/{$path}?".http_build_query($query);

foreach ([['purchase-orders', 'total:desc'], ['requisitions', 'total:desc'], ['vendors', 'name:asc'], ['receipts', 'number:asc']] as [$path, $sort]) {
    $calls[] = ['web', $user('manager'), 'manager', $table($path, ['search' => 'nusantara'])];
    $calls[] = ['web', $user('manager'), 'manager', $table($path, ['sort' => $sort])];
    $calls[] = ['web', $user('manager'), 'manager', $table($path, ['page' => 90])];
}

$calls[] = ['web', $user('finance'), 'finance', $table('invoices', ['search' => 'INV'])];
$calls[] = ['web', $user('auditor'), 'auditor', $table('audit-trail', ['search' => 'PO'])];

// Halaman detail, termasuk vendor dan anggaran dengan riwayat terpanjang.
$details = [
    'purchase-orders' => DB::table('purchase_orders')->where('status', 'closed')->max('id'), 'requisitions' => DB::table('purchase_requisitions')->max('id'),
    'invoices' => DB::table('invoices')->max('id'), 'receipts' => DB::table('receipts')->max('id'), 'contracts' => DB::table('contracts')->max('id'),
    'vendors' => DB::table('purchase_orders')->groupBy('vendor_id')->orderByRaw('COUNT(*) DESC')->value('vendor_id'),
    'budgets' => DB::table('budget_entries')->groupBy('budget_id')->orderByRaw('COUNT(*) DESC')->value('budget_id'),
];

foreach ($details as $path => $id) {
    $account = in_array($path, ['invoices', 'budgets'], true) ? 'finance' : 'manager';
    $calls[] = ['web', $user($account), $account, "/admin/{$path}/{$id}"];
}

// Token dibuat langsung karena IssueApiToken meminta kata sandi pemiliknya.
$token = $user('finance')->createToken('uji kinerja', array_column(ApiScope::cases(), 'value'), now()->addHour())->plainTextToken;

foreach (['vendors', 'purchase-requisitions', 'purchase-orders', 'contracts', 'receipts', 'invoices', 'items', 'budgets'] as $path) {
    $calls[] = ['api', $user('finance'), 'API finance', "/api/v1/{$path}?per_page=100"];
}

foreach (['', 'opportunities', 'orders', 'contracts', 'invoices'] as $path) {
    $calls[] = ['vendor', VendorUser::query()->where('email', 'vendor01@demo.test')->sole(), 'vendor01', rtrim("/vendor/{$path}", '/')];
}

$failed = 0;
printf("%-11s %-44s %4s %7s %7s %5s %7s\n", 'Akun', 'Alamat', 'HTTP', 'ms', 'SQL ms', 'Query', 'Terlama');

foreach ($calls as [$guard, $account, $name, $path]) {
    $call($guard, $account, $path);
    $worst = [0, -1, 0];

    foreach ([1, 2] as $round) {
        $result = $call($guard, $account, $path);

        if ($result[1] > $worst[1]) {
            $worst = $result;
            $seen = $queries;
        }
    }

    [$status, $time] = $worst;
    $shapes = array_count_values(array_map(fn (array $query): string => preg_replace('/\bin \([\d?, ]+\)/', 'in (?)', $query[0]), $seen));
    $repeated = array_filter($shapes, fn (int $count): bool => $count > REPEATS);
    usort($seen, fn (array $a, array $b): int => $b[1] <=> $a[1]);
    // Filament membaca isian tabel di halaman detail berkali-kali dengan jumlah tetap, tidak bertambah menurut barisnya.
    $repeated = preg_match('#/\d+$#', $path) === 1 ? [] : $repeated;
    $bad = $status !== 200 || $time > LIMIT_MS || $repeated !== [];
    $failed += (int) $bad;
    printf("%-11s %-44s %4d %7d %7d %5d %7d %s\n", $name, $path, $status, $time, array_sum(array_column($seen, 1)), count($seen), $seen[0][1] ?? 0, $bad ? 'PERIKSA' : '');

    foreach ($repeated as $sql => $count) {
        echo "    {$count}x ", substr($sql, 0, 260), "\n";
    }

    if (($seen[0][1] ?? 0) > 300) {
        echo '    ', (int) $seen[0][1], ' ms ', substr($seen[0][0], 0, 700), "\n";
    }
}

echo $failed === 0 ? "Semua halaman memenuhi batas.\n" : "{$failed} halaman perlu diperiksa.\n";
exit($failed === 0 ? 0 : 1);
