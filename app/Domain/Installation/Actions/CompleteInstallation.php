<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Actions\CreateInitialAdmin;
use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\ReplaceApprovalRules;
use App\Domain\Installation\InstallationState;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Settings\UpdateSettings;
use App\Support\Version;
use Closure;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Menyimpan seluruh isian wizard dalam satu transaksi. Bila satu bagian ditolak, instalasi tetap kosong. */
class CompleteInstallation extends Action
{
    public function __construct(
        private readonly InstallationState $state,
        private readonly CreateInitialAdmin $createAdmin,
        private readonly UpdateSettings $updateSettings,
        private readonly SaveDivision $saveDivision,
        private readonly ReplaceApprovalRules $replaceRules,
        private readonly SetModuleState $setModule,
    ) {}

    /**
     * @param array{
     *     admin?: array{name?: mixed, email?: mixed, password?: mixed},
     *     settings?: array<string, mixed>,
     *     divisions?: list<array{code?: mixed, name?: mixed}>,
     *     rules?: list<array<string, mixed>>,
     *     modules?: array<string, mixed>,
     * } $data Kunci `settings` adalah kunci pengaturan, dan kunci `modules` adalah kode modul
     */
    public function execute(#[SensitiveParameter] array $data, #[SensitiveParameter] mixed $code, ?string $ip = null): User
    {
        if ($this->state->isInstalled()) {
            throw new BusinessRuleException(__('Aplikasi sudah dipasang. Wizard tidak dapat dijalankan lagi.'));
        }

        $this->state->verifyCode($code, $ip);

        if (($data['divisions'] ?? []) === []) {
            throw ValidationException::withMessages(['divisions' => __('Isi minimal satu divisi.')]);
        }

        return $this->transact(null, function () use ($data): User {
            $admin = $data['admin'] ?? [];
            $text = fn (mixed $value): string => is_string($value) ? $value : '';
            // Pembuatan admin mengunci peran Super Administrator, sehingga dua wizard bersamaan tidak dapat selesai keduanya.
            $user = $this->within('admin', fn (): User => $this->createAdmin->execute($text($admin['name'] ?? null), $text($admin['email'] ?? null), $text($admin['password'] ?? null)));

            $this->within('settings', fn () => $this->updateSettings->execute($user, $data['settings'] ?? []));

            foreach ($data['divisions'] as $index => $division) {
                $this->within("divisions.{$index}", fn () => $this->saveDivision->execute($user, [...$division, 'is_active' => true]));
            }

            if (isset($data['rules'])) {
                $this->replaceRules->execute($user, $data['rules']);
            }

            foreach (Module::cases() as $module) {
                $this->setModule->execute($user, $module, (bool) ($data['modules'][$module->value] ?? true));
            }

            $this->transact($user, fn () => Audit::record('installation.completed', properties: ['note' => __('Versi :version', ['version' => Version::CURRENT])]));

            return $user;
        });
    }

    /**
     * Menambahkan nama bagian ke galat validasi agar layar menandai isian yang tepat.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function within(string $section, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => ["{$section}.{$key}" => $messages])->all());
        }
    }
}
