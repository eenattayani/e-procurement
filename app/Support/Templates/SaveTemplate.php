<?php

namespace App\Support\Templates;

use App\Domain\Administration\Models\User;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/** Setiap perubahan membuat versi baru, sehingga isi lama tetap dapat ditelusuri. */
class SaveTemplate extends Action
{
    public function __construct(private readonly TemplateRenderer $renderer) {}

    /** @param array{subject: mixed, body: mixed} $data */
    public function execute(User $actor, TemplateCode $code, array $data): DocumentTemplate
    {
        $this->authorize($actor, 'create', DocumentTemplate::class);

        $validated = Validator::make($data, [
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ], attributes: ['subject' => $code->channel() === 'pdf' ? __('Judul') : __('Subjek'), 'body' => __('Isi')])
            ->after(function (ValidatorInstance $validator) use ($code): void {
                foreach (['subject', 'body'] as $field) {
                    $unknown = $this->renderer->unknownPlaceholders($code, (string) ($validator->getData()[$field] ?? ''));

                    if ($unknown !== []) {
                        $validator->errors()->add($field, __('Placeholder tidak dikenal: :names.', ['names' => implode(', ', $unknown)]));
                    }
                }
            })
            ->validate();

        return $this->transact($actor, function () use ($actor, $code, $validated): DocumentTemplate {
            $versions = DocumentTemplate::query()
                ->where(['code' => $code, 'channel' => $code->channel()])
                ->lockForUpdate()
                ->get();

            $versions->where('is_active', true)->each(fn (DocumentTemplate $old) => $old->update(['is_active' => false]));

            return DocumentTemplate::query()->create([
                ...$validated,
                'code' => $code,
                'channel' => $code->channel(),
                'version' => ((int) $versions->max('version')) + 1,
                'is_active' => true,
                'created_by' => $actor->id,
            ]);
        });
    }
}
