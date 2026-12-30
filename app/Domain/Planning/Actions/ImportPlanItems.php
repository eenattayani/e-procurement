<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Category;
use App\Domain\Planning\Models\ImportBatch;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanItemRules;
use App\Domain\Planning\PlanItemSheet;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\FileType;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Baris yang benar langsung masuk. Baris yang salah dilaporkan beserta nomor dan alasannya. */
class ImportPlanItems extends PlanAction
{
    public function __construct(private readonly PlanItemSheet $sheet, private readonly StorePrivateFile $storeFile) {}

    public function execute(User $actor, ProcurementPlan $plan, mixed $file): ImportBatch
    {
        $this->authorize($actor, 'update', $plan);

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas Excel lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $plan, $file): ImportBatch {
            $plan = $this->lockDraft($plan);
            $batch = (new ImportBatch)->forceFill(['type' => 'plan_items', 'created_by' => $actor->id]);
            $batch->target()->associate($plan);
            $batch->save();

            // Jenis dan ukuran berkas diperiksa di sini, sebelum isinya dibaca.
            $this->storeFile->execute($actor, $file, 'import', $batch, [FileType::Xlsx]);
            $rows = $this->sheet->read($file->getRealPath());

            if ($rows === []) {
                throw new BusinessRuleException(__('Berkas tidak berisi data.'));
            }

            $categories = Category::query()->where('is_active', true)->pluck('id', 'code')->all();
            $seen = $plan->items()->get()->mapWithKeys(fn (ProcurementPlanItem $item): array => [$this->fingerprint($item->only(['category_id', 'name', 'planned_month'])) => true])->all();
            $failed = 0;

            foreach ($rows as $number => $row) {
                $errors = $this->import($plan, $row, $categories, $seen);

                if ($errors !== []) {
                    $failed++;
                    $batch->failures()->create(['row_number' => $number, 'payload' => $row, 'errors' => $errors]);
                }
            }

            $batch->forceFill(['total' => count($rows), 'success' => count($rows) - $failed, 'failed' => $failed])->save();
            Audit::record('plan.imported', $plan, properties: ['note' => __(':success baris masuk, :failed baris gagal.', ['success' => $batch->success, 'failed' => $failed])]);

            return $batch;
        });
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, int>  $categories
     * @param  array<string, bool>  $seen
     * @return list<string> Alasan gagal. Kosong berarti sudah tersimpan.
     */
    private function import(ProcurementPlan $plan, array $row, array $categories, array &$seen): array
    {
        $code = Str::upper($row['category']);
        $data = [
            'category_id' => $categories[$code] ?? null,
            'name' => $row['name'],
            'funding_source' => $row['funding_source'],
            'estimated_amount' => Money::normalizeInput($row['estimated_amount']),
            'planned_month' => $row['planned_month'],
        ];
        $rules = PlanItemRules::rules();
        // Kategori sudah dicocokkan sekaligus, sehingga tidak perlu satu query per baris.
        $rules['category_id'] = ['required'];

        $validator = Validator::make($data, $rules, [
            'category_id.required' => $code === '' ? __('Kode kategori wajib diisi.') : __('Kategori :code tidak ditemukan atau nonaktif.', ['code' => $code]),
        ], PlanItemRules::attributes());

        if ($validator->fails()) {
            // Satu alasan per kolom sudah cukup untuk memperbaikinya.
            return array_values(array_map(fn (array $messages): string => $messages[0], $validator->errors()->messages()));
        }

        $fingerprint = $this->fingerprint($data);

        if (isset($seen[$fingerprint])) {
            return [__('Item yang sama untuk bulan ini sudah ada di rencana.')];
        }

        $seen[$fingerprint] = true;
        $plan->items()->make($validator->validated())->forceFill(['lineage' => (string) Str::ulid()])->save();

        return [];
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data): string
    {
        return $data['category_id'].'|'.Str::lower(Str::squish((string) $data['name'])).'|'.(int) $data['planned_month'];
    }
}
