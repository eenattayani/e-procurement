<?php

use App\Support\Actions\Action;
use App\Support\Policies\InternalPolicy;

arch('tidak ada fungsi debug')->expect(['dd', 'dump', 'ray', 'var_dump', 'eval'])->not->toBeUsed();
arch('enum domain')->expect('App\Domain')->enums()->toBeStringBackedEnums();
arch('action mewarisi dasar yang sama')->expect(['App\Domain\Administration\Actions', 'App\Domain\Master\Actions', 'App\Domain\Vendor\Actions', 'App\Domain\Approval\Actions', 'App\Domain\Budget\Actions', 'App\Domain\Planning\Actions', 'App\Domain\Installation\Actions', 'App\Domain\Requisition\Actions', 'App\Domain\Sourcing\Actions', 'App\Domain\Evaluation\Actions', 'App\Domain\Ordering\Actions', 'App\Domain\Tendering\Actions', 'App\Domain\Contract\Actions', 'App\Domain\Receiving\Actions', 'App\Domain\Invoicing\Actions', 'App\Domain\Performance\Actions', 'App\Domain\Reporting\Actions', 'App\Domain\Integration\Actions'])->toExtend(Action::class);
arch('kode inti tidak bergantung pada kode klien')->expect('App\Extensions')->not->toBeUsedIn(['App\Domain', 'App\Support', 'App\Filament', 'App\Http']);
arch('domain tidak bergantung pada layar')->expect('App\Filament')->not->toBeUsedIn(['App\Domain', 'App\Support']);
arch('policy internal menolak secara bawaan')->expect(['App\Domain\Administration\Policies', 'App\Domain\Master\Policies', 'App\Domain\Vendor\Policies', 'App\Domain\Approval\Policies', 'App\Domain\Budget\Policies', 'App\Domain\Planning\Policies', 'App\Domain\Installation\Policies', 'App\Domain\Requisition\Policies', 'App\Domain\Sourcing\Policies', 'App\Domain\Evaluation\Policies', 'App\Domain\Ordering\Policies', 'App\Domain\Tendering\Policies', 'App\Domain\Contract\Policies', 'App\Domain\Receiving\Policies', 'App\Domain\Invoicing\Policies', 'App\Domain\Performance\Policies', 'App\Domain\Reporting\Policies', 'App\Domain\Integration\Policies'])->toExtend(InternalPolicy::class);

function sourceFiles(string $directory): array
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/'.$directory, FilesystemIterator::SKIP_DOTS));

    return array_filter(array_map(strval(...), iterator_to_array($files, false)), fn (string $file): bool => str_ends_with($file, '.php'));
}

it('tidak memakai float untuk uang, kuantitas, atau kolom database', function () {
    $violations = [];

    foreach ([...sourceFiles('app'), ...sourceFiles('database')] as $file) {
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            $isFloat = is_array($token) && ($token[0] === T_DOUBLE_CAST
                || ($token[0] === T_STRING && in_array(strtolower($token[1]), ['float', 'floatval', 'double', 'doubleval'], true)));

            if ($isFloat) {
                $violations[] = "{$file}:{$token[2]}";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('tidak menulis langsung ke database dari layar', function () {
    foreach ([...sourceFiles('app/Filament'), ...sourceFiles('app/Http')] as $file) {
        expect(preg_match('/(->|::)(save|create|update|forceFill|insert|updateOrCreate|syncRoles|syncPermissions)\(/', (string) file_get_contents($file)))
            ->toBe(0, "Penulisan langsung di {$file}. Gunakan Action.");
    }
});

it('hanya membaca dan menulis isi sampul penawaran lewat satu pintu', function () {
    // RecordActivity hanya menyensor nama kolomnya.
    $allowed = ['SealedBidReader.php', 'SealedBidWriter.php', 'BidEnvelope.php', 'RecordActivity.php'];

    foreach (sourceFiles('app') as $file) {
        if (! in_array(basename($file), $allowed, true)) {
            expect(str_contains((string) file_get_contents($file), 'ciphertext'))->toBeFalse("Isi sampul dibaca di {$file}. Gunakan SealedBidReader.");
        }
    }
});
