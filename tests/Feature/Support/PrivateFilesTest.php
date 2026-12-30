<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\AuditEntry;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use App\Support\Settings\UpdateSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => Storage::fake('private'));

const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

function officeFile(string $entry, ?string $extra = null): string
{
    $path = tempnam(sys_get_temp_dir(), 'ofc');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach (array_filter(['[Content_Types].xml', $entry, $extra]) as $name) {
        $zip->addFromString($name, '<x/>');
    }
    $zip->close();

    return tap((string) file_get_contents($path), fn () => unlink($path));
}

function upload(string $name, string $content, ?Vendor $owner = null): PrivateFile
{
    return app(StorePrivateFile::class)->execute(User::factory()->create(), UploadedFile::fake()->createWithContent($name, $content), 'legal', $owner);
}

it('menyimpan dengan nama acak dan memeriksa isi', function () {
    $file = upload('../../Akta (1).pdf', PDF);

    expect($file->original_name)->toBe('Akta (1).pdf')->and($file->mime)->toBe('application/pdf')
        ->and($file->path)->not->toContain('Akta')->and($file->sha256)->toBe(hash('sha256', PDF));
    Storage::disk('private')->assertExists($file->path);
});

it('menerima dokumen Office yang sah', function () {
    expect(upload('a.docx', officeFile('word/document.xml'))->mime)->toContain('wordprocessingml')
        ->and(upload('b.xlsx', officeFile('xl/workbook.xml'))->mime)->toContain('spreadsheetml');
});

it('menolak berkas berbahaya, palsu, atau kosong', function (string $name, string $content) {
    expect(fn () => upload($name, $content))->toThrow(ValidationException::class);
    expect(PrivateFile::query()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'php menyamar pdf' => ['a.pdf', '<?php system($_GET[1]);'],
    'pdf berekstensi php' => ['a.php', PDF],
    'html' => ['a.html', '<html><script>1</script></html>'],
    'svg' => ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'],
    'zip biasa' => ['a.docx', fn () => officeFile('acak.txt')],
    'docx bermakro' => ['a.docx', fn () => officeFile('word/document.xml', 'word/vbaProject.bin')],
    'kosong' => ['a.pdf', ''],
]);

it('menerapkan batas ukuran dari pengaturan', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['files.max_upload_mb' => 1]);
    upload('a.pdf', PDF.str_repeat(' ', 1024 * 1024));
})->throws(ValidationException::class, '1 MB');

it('menghapus berkas bila transaksi dibatalkan', function () {
    try {
        DB::transaction(function () {
            upload('a.pdf', PDF);
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect(Storage::disk('private')->allFiles())->toBe([]);
});

describe('unduhan', function () {
    beforeEach(function () {
        $this->vendor = Vendor::factory()->create();
        $this->file = upload('akta.pdf', PDF, $this->vendor);
    });

    it('diizinkan untuk pemilik dan petugas, lalu diaudit', function () {
        $owner = VendorUser::factory()->create(['vendor_id' => $this->vendor->id]);
        $this->actingAs($owner, 'vendor')->get($this->file->url())->assertOk()->assertDownload('akta.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        auth('vendor')->logout();
        $this->actingAs(internalUser(RoleName::ProcurementOfficer), 'web')->get($this->file->url())->assertOk();

        expect(AuditEntry::query()->where('event', 'file.downloaded')->count())->toBe(2);
    });

    it('menghasilkan 404 untuk tamu, vendor lain, dan peran tanpa izin', function () {
        $this->get($this->file->url())->assertNotFound();
        $this->actingAs(VendorUser::factory()->create(), 'vendor')->get($this->file->url())->assertNotFound();
        auth('vendor')->logout();
        $this->actingAs(internalUser(RoleName::Requester), 'web')->get($this->file->url())->assertNotFound();
        $this->get('/files/'.fake()->uuid())->assertNotFound();
    });

    it('ditolak bila 2FA wajib belum aktif atau akun nonaktif', function () {
        $this->actingAs(User::factory()->role(RoleName::Finance)->create(), 'web')->get($this->file->url())->assertNotFound();
        $inactive = User::factory()->inactive()->withMfa()->role(RoleName::ProcurementOfficer)->create();
        $this->actingAs($inactive, 'web')->get($this->file->url())->assertNotFound();
    });

    it('tidak tersedia lewat URL storage', function () {
        $this->get('/storage/'.$this->file->path)->assertNotFound();
    });
});
