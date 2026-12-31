<?php

namespace App\Support\Settings;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Audit\RecordActivity;
use App\Support\Files\FileType;
use App\Support\Files\StorePrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdateSettings extends Action
{
    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly Settings $settings,
        private readonly StorePrivateFile $storeFile,
    ) {}

    /** @param array<string, mixed> $values Kunci pengaturan dan nilai barunya. */
    public function execute(User $actor, array $values): void
    {
        $this->authorize($actor, 'update', Setting::class);

        $values = $this->validate($values);

        $this->transact($actor, function () use ($actor, $values): void {
            $old = $new = [];

            foreach ($values as $key => $value) {
                $definition = $this->registry->get($key);
                $isSecret = $definition->type === SettingType::Secret;

                if ($isSecret && blank($value)) {
                    continue;
                }

                if ($value instanceof UploadedFile) {
                    $value = $this->storeFile->execute($actor, $value, 'branding', allowed: [FileType::Png, FileType::Jpg])->uuid;
                }

                $value = $definition->cast($value === '' ? null : $value);
                $current = $this->settings->get($key);

                if ($value === $current) {
                    continue;
                }

                Setting::query()->updateOrCreate(['key' => $key], [
                    'value' => $isSecret ? Crypt::encryptString((string) $value) : $value,
                    'is_encrypted' => $isSecret,
                    'updated_by' => $actor->id,
                ]);

                $old[$key] = $isSecret && $current !== null ? RecordActivity::MASK : $current;
                $new[$key] = $isSecret ? RecordActivity::MASK : $value;
            }

            if ($new !== []) {
                Audit::record('settings.updated', old: $old, new: $new);
            }

            DB::afterCommit(fn () => $this->settings->flush());
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function validate(array $values): array
    {
        $rules = $labels = [];
        // Pengaturan yang dibandingkan dengan pengaturan lain memakai nilai saat ini bila tidak ikut diubah.
        $data = collect($this->registry->all())
            ->filter(fn (SettingDefinition $definition): bool => in_array($definition->type, [SettingType::Money, SettingType::Integer], true))
            ->mapWithKeys(fn (SettingDefinition $definition): array => [$definition->field() => $this->settings->get($definition->key)])
            ->all();

        foreach ($values as $key => $value) {
            $definition = $this->registry->get($key);
            $field = $definition->field();

            $data[$field] = $value;
            $labels[$field] = $definition->label;
            $rules[$field] = match (true) {
                $definition->type === SettingType::Image => ['nullable'],
                default => $definition->rules,
            };

            if ($definition->type === SettingType::MultiSelect) {
                $rules[$field.'.*'] = [Rule::in(array_map(strval(...), array_keys($definition->optionList())))];
            }

            // Gambar hanya boleh berupa unggahan baru, nilai lama, atau dikosongkan.
            if ($definition->type === SettingType::Image && ! $value instanceof UploadedFile) {
                $rules[$field][] = Rule::in([$this->settings->get($key)]);
            }
        }

        Validator::make($data, $rules, attributes: $labels)->validate();

        return $values;
    }
}
