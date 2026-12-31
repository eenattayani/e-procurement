<?php

namespace App\Http\Api;

use App\Domain\Integration\Enums\ApiScope;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\ContractController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\ReadController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\RequisitionController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\VendorController;
use App\Support\Settings\Settings;

/** Dokumen OpenAPI 3.1. Bagian baca dibentuk dari controller, dan bagian tulis dinyatakan di sini. */
class OpenApi
{
    public const string VERSION = '1.0.0';

    /** @var array<string, class-string<ReadController>> Alamat dan controller-nya. Dipakai juga oleh routes/api.php */
    public const array READABLE = [
        'vendors' => VendorController::class,
        'purchase-requisitions' => RequisitionController::class,
        'purchase-orders' => PurchaseOrderController::class,
        'contracts' => ContractController::class,
        'receipts' => ReceiptController::class,
        'invoices' => InvoiceController::class,
        'items' => ItemController::class,
        'budgets' => BudgetController::class,
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, mixed> */
    public function document(): array
    {
        $paths = ['/token' => ['get' => $this->operation('getToken', __('Token'), __('Memeriksa token yang sedang dipakai'), null, [200 => $this->content(__('Keterangan token'), ['type' => 'object', 'properties' => ['data' => Field::schemaOf(TokenController::fields())], 'required' => ['data']])])]];
        $schemas = ['Error' => $this->errorSchema()];

        foreach (self::READABLE as $path => $controller) {
            $name = $controller::name();
            $schemas[$name.'Summary'] = Field::schemaOf($controller::fields());
            $schemas[$name] = Field::schemaOf([...$controller::fields(), ...$controller::detailFields()]);
            $module = $controller::module();
            $note = $module === null ? '' : ' '.__('Dijawab 404 bila modul :module dimatikan.', ['module' => $module->label()]);

            $paths["/{$path}"]['get'] = [
                ...$this->operation("list{$name}", $controller::label(), __('Daftar :label', ['label' => $controller::label()]).'.'.$note, $controller::scope(), [
                    200 => $this->content(__('Satu halaman data'), [
                        'type' => 'object', 'required' => ['data', 'meta'],
                        'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => "#/components/schemas/{$name}Summary"]], 'meta' => ['$ref' => '#/components/schemas/Page']],
                    ]),
                ], [422]),
                'parameters' => [...$this->filters($controller::filters()), ...$this->paging()],
            ];
            $paths["/{$path}/{id}"]['get'] = [
                ...$this->operation("get{$name}", $controller::label(), __('Rincian :label', ['label' => $controller::label()]).'.'.$note, $controller::scope(), [200 => $this->record($name)], [404]),
                'parameters' => [$this->id()],
            ];
        }

        $schemas['Page'] = ['type' => 'object', 'required' => ['page', 'per_page', 'total', 'last_page'], 'properties' => array_fill_keys(['page', 'per_page', 'total', 'last_page'], ['type' => 'integer'])];
        $this->addWrites($paths);

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => $this->settings->string('identity.product_name').' API', 'version' => self::VERSION, 'description' => $this->introduction()],
            'servers' => [['url' => url('/api/v1')]],
            'security' => [['token' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['token' => ['type' => 'http', 'scheme' => 'bearer', 'description' => __('Token dari menu Konfigurasi > Token API')]],
                'schemas' => $schemas,
            ],
        ];
    }

    private function introduction(): string
    {
        return implode("\n\n", [
            __('Kirim token di header "Authorization: Bearer <token>". Setiap permintaan memerlukan cakupan token dan izin pada akun pemiliknya.'),
            __('Nominal dan kuantitas berupa teks desimal, misalnya "1250000.00". Waktu memakai UTC, dan tanggal tanpa jam memakai zona waktu perusahaan.'),
            __('Batas permintaan adalah :limit per menit untuk setiap token. Sisa jatah ada di header X-RateLimit-Remaining.', ['limit' => $this->settings->integer('api.rate_limit')]),
            __('Untuk sinkronisasi, simpan waktu mulai permintaan pertama, telusuri semua halaman dengan sort=id, lalu kirim waktu itu sebagai updated_since pada sinkronisasi berikutnya.'),
        ]);
    }

    /** @param array<string, mixed> $paths */
    private function addWrites(array &$paths): void
    {
        $text = fn (string $description, int $max): array => ['type' => 'string', 'maxLength' => $max, 'description' => $description];
        $money = fn (string $description): array => ['type' => ['string', 'integer'], 'description' => $description, 'example' => '1250000.00'];
        $item = [
            'code' => $text(__('Kode unik'), 50), 'name' => $text(__('Nama'), 255), 'category_code' => $text(__('Kode kategori yang aktif'), 50), 'unit_code' => $text(__('Kode satuan yang aktif'), 50),
            'specification' => ['type' => ['string', 'null'], 'maxLength' => 5000, 'description' => __('Spesifikasi')],
            'reference_price' => ['type' => ['string', 'integer', 'null'], 'description' => __('Harga acuan'), 'example' => '1250000.00'],
            'is_active' => ['type' => 'boolean', 'description' => __('Aktif'), 'default' => true],
        ];

        $paths['/items']['post'] = $this->write('createItem', __('Barang dan jasa'), __('Menambah barang atau jasa'), ApiScope::ItemsWrite, $item, ['code', 'name', 'category_code', 'unit_code'], 'Item', 201, [409]);
        unset($item['is_active']['default']);
        $paths['/items/{id}']['patch'] = [
            ...$this->write('updateItem', __('Barang dan jasa'), __('Mengubah barang atau jasa. Field yang tidak dikirim tidak berubah'), ApiScope::ItemsWrite, $item, [], 'Item', 200, [404, 409]),
            'parameters' => [$this->id()],
        ];
        $paths['/budgets']['post'] = $this->write('createBudget', __('Anggaran'), __('Membuat pos anggaran beserta alokasi awalnya'), ApiScope::BudgetsWrite, [
            'fiscal_year' => ['type' => 'integer', 'minimum' => 2000, 'maximum' => 2100, 'description' => __('Tahun anggaran')], 'code' => $text(__('Kode, unik per tahun'), 50), 'name' => $text(__('Nama'), 150),
            'division_code' => $text(__('Kode divisi'), 50), 'category_code' => ['type' => ['string', 'null'], 'description' => __('Kode kategori. Kosong berarti semua kategori')],
            'funding_source' => $text(__('Sumber anggaran'), 100), 'allocated' => $money(__('Alokasi awal')), 'reason' => $text(__('Keterangan mutasi'), 500),
        ], ['fiscal_year', 'code', 'name', 'division_code', 'funding_source', 'allocated'], 'Budget', 201, [409]);
        $paths['/budgets/{id}/allocation']['put'] = [
            ...$this->write('allocateBudget', __('Anggaran'), __('Menetapkan total alokasi. Nilainya total baru, bukan tambahan, sehingga aman dikirim ulang'), ApiScope::BudgetsWrite,
                ['allocated' => $money(__('Total alokasi baru')), 'reason' => $text(__('Alasan'), 500)], ['allocated', 'reason'], 'Budget', 200, [404]),
            'parameters' => [$this->id()],
        ];
        $paths['/invoices/{id}/payments']['post'] = [
            ...$this->write('recordPayment', 'Invoice', __('Mencatat pembayaran yang sudah dilakukan. Statusnya menjadi dibayar sebagian atau lunas. Nomor referensi yang sama ditolak, sehingga aman dikirim ulang'), ApiScope::PaymentsWrite, [
                'amount' => $money(__('Nominal, tidak melebihi sisa tagihan')), 'paid_at' => ['type' => 'string', 'format' => 'date', 'description' => __('Tanggal bayar')], 'reference' => $text(__('Nomor referensi, unik per invoice'), 100),
                'file' => ['type' => 'string', 'contentMediaType' => 'application/octet-stream', 'description' => __('Bukti bayar (pdf, jpg, png, docx, atau xlsx)')],
            ], ['amount', 'paid_at', 'reference', 'file'], 'Invoice', 201, [404], 'multipart/form-data'),
            'parameters' => [$this->id()],
        ];
    }

    /**
     * @param  array<int, mixed>  $responses
     * @param  list<int>  $errors
     * @return array<string, mixed>
     */
    private function operation(string $id, string $tag, string $summary, ?ApiScope $scope, array $responses, array $errors = []): array
    {
        $descriptions = [
            401 => __('Token tidak ada, salah, atau kedaluwarsa'), 403 => __('Cakupan token atau izin akun tidak cukup'), 404 => __('Data tidak ditemukan atau di luar jangkauan akun'),
            409 => __('Kode yang sama baru saja dibuat permintaan lain'), 422 => __('Data tidak valid atau melanggar aturan bisnis'), 429 => __('Melewati batas permintaan. Tunggu sesuai header Retry-After'),
        ];
        $codes = array_unique([401, 403, ...$errors, 429]);
        sort($codes);

        foreach ($codes as $code) {
            $responses[$code] = $this->content($descriptions[$code], ['$ref' => '#/components/schemas/Error']);
        }

        return [
            'operationId' => $id, 'tags' => [$tag], 'summary' => $summary,
            ...($scope === null ? [] : ['description' => __('Cakupan token: :scope', ['scope' => $scope->value])]),
            'responses' => $responses,
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @param  list<int>  $errors
     * @return array<string, mixed>
     */
    private function write(string $id, string $tag, string $summary, ApiScope $scope, array $properties, array $required, string $result, int $status, array $errors, string $type = 'application/json'): array
    {
        return [
            ...$this->operation($id, $tag, $summary, $scope, [$status => $this->record($result)], [...$errors, 422]),
            'requestBody' => ['required' => true, 'content' => [$type => ['schema' => ['type' => 'object', 'properties' => $properties, ...($required === [] ? [] : ['required' => $required])]]]],
        ];
    }

    /** @return array<string, mixed> */
    private function record(string $name): array
    {
        return $this->content(__('Data lengkap'), ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => ['$ref' => "#/components/schemas/{$name}"]]]);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function content(string $description, array $schema): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
    }

    /** @return array<string, mixed> */
    private function errorSchema(): array
    {
        return ['type' => 'object', 'required' => ['message'], 'properties' => [
            'message' => ['type' => 'string'],
            'errors' => ['type' => 'object', 'description' => __('Pesan per field, hanya pada galat 422'), 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
        ]];
    }

    /** @return array<string, mixed> */
    private function id(): array
    {
        return ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]];
    }

    /**
     * @param  array<string, Filter>  $filters
     * @return list<array<string, mixed>>
     */
    private function filters(array $filters): array
    {
        return array_map(fn (string $name, Filter $filter): array => ['name' => $name, 'in' => 'query', 'description' => $filter->description, 'schema' => $filter->schema], array_keys($filters), array_values($filters));
    }

    /** @return list<array<string, mixed>> */
    private function paging(): array
    {
        return [
            ['name' => 'sort', 'in' => 'query', 'description' => __('Urutan menurut ID. -id berarti terbaru lebih dulu'), 'schema' => ['type' => 'string', 'enum' => ['id', '-id'], 'default' => '-id']],
            ['name' => 'page', 'in' => 'query', 'description' => __('Halaman'), 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
            ['name' => 'per_page', 'in' => 'query', 'description' => __('Jumlah data per halaman'), 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ReadController::MAX_PER_PAGE, 'default' => ReadController::PER_PAGE]],
        ];
    }
}
