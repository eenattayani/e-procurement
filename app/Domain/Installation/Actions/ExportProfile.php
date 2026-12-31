<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Profile\ProfileFile;
use App\Domain\Installation\Profile\ProfileReader;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Settings\Setting;
use Illuminate\Validation\ValidationException;

/** Tidak pernah memuat kata sandi, token, akun, atau data transaksi (PRD 9.2). */
class ExportProfile extends Action
{
    public function __construct(private readonly ProfileReader $reader) {}

    /**
     * @param  list<ProfileSection>  $sections
     * @return string Isi berkas JSON
     */
    public function execute(User $actor, array $sections): string
    {
        $this->authorize($actor, 'update', Setting::class);

        if ($sections === []) {
            throw ValidationException::withMessages(['sections' => __('Pilih minimal satu bagian.')]);
        }

        return $this->transact($actor, function () use ($actor, $sections): string {
            $data = [];

            foreach ($sections as $section) {
                $this->authorize($actor, 'viewAny', $section->model());
                $data[$section->value] = $this->reader->data($section);
            }

            Audit::record('profile.exported', new: ['sections' => array_keys($data)]);

            return ProfileFile::encode($data);
        });
    }
}
