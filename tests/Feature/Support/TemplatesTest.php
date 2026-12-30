<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\Pages\ManageTemplates;
use App\Support\Templates\DocumentTemplate;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

function saveTemplate(string $body, string $subject = 'Halo'): DocumentTemplate
{
    return app(SaveTemplate::class)->execute(superAdmin(), TemplateCode::PasswordChanged, compact('subject', 'body'));
}

it('mengganti placeholder dan memakai versi terbaru', function () {
    saveTemplate('v1');
    $second = saveTemplate('Halo {{ nama }} dari {{nama_perusahaan}}');

    $content = app(TemplateRenderer::class)->render(TemplateCode::PasswordChanged, ['nama' => 'Budi']);
    expect($content['body'])->toBe('Halo Budi dari Perusahaan Anda')->and($second->version)->toBe(2)
        ->and(DocumentTemplate::query()->where('is_active', true)->count())->toBe(1)
        ->and(DocumentTemplate::query()->count())->toBe(2);
});

it('menolak placeholder tidak dikenal', function (string $body) {
    saveTemplate($body);
})->with(['{{ password }}', '{{ config("app.key") }}', '{{ $user->password }}'])->throws(ValidationException::class);

it('tidak pernah menjalankan kode atau HTML dari isi template dan data', function () {
    saveTemplate('@php echo 1+1; @endphp <script>x</script> {{ nama }}');
    $user = User::factory()->make(['name' => '<img src=x> {{ waktu }}']);

    $html = (string) (new TemplatedNotification(TemplateCode::PasswordChanged, ['waktu' => 'RAHASIA']))->toMail($user)->render();
    expect($html)->toContain('@php echo 1+1; @endphp')->toContain('&lt;script&gt;')->toContain('&lt;img src=x&gt; {{ waktu }}')->not->toContain('<script>')->not->toContain('RAHASIA');
});

it('dikirim lewat antrean terenkripsi dan tersimpan di kotak notifikasi', function () {
    $user = User::factory()->create();
    $notification = new TemplatedNotification(TemplateCode::PasswordChanged, ['waktu' => 'sekarang']);
    expect($notification)->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class);

    $user->notify($notification);
    expect($user->notifications()->sole()->data['title'])->toContain('Kata sandi');
});

it('diubah lewat layar dan menampilkan galat pada field', function () {
    actingInAdmin(superAdmin());
    livewire(ManageTemplates::class)
        ->callAction('editTemplate', ['subject' => 'Baru', 'body' => 'Isi {{ nama }}'], ['code' => 'mfa_reset'])->assertHasNoFormErrors()
        ->callAction('editTemplate', ['subject' => 'Baru', 'body' => '{{ salah }}'], ['code' => 'mfa_reset'])->assertHasErrors(['mountedActions.0.data.body']);
    expect(DocumentTemplate::query()->sole()->subject)->toBe('Baru');
});

it('menolak pengguna tanpa izin', function () {
    app(SaveTemplate::class)->execute(internalUser(RoleName::Auditor), TemplateCode::MfaReset, ['subject' => 'a', 'body' => 'b']);
})->throws(AuthorizationException::class);
