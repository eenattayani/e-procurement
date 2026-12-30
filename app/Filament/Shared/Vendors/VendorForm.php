<?php

namespace App\Filament\Shared\Vendors;

use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Models\Vendor;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldForm;
use App\Support\Files\FileType;
use App\Support\Settings\Settings;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;

/** Formulir yang sama untuk petugas dan portal vendor. */
final class VendorForm
{
    /**
     * @param  bool  $identityLocked  Identitas hukum hanya dibaca, untuk vendor yang sudah diverifikasi
     * @return list<Section>
     */
    public static function components(bool $identityLocked = false): array
    {
        $customFields = CustomFieldForm::components(CustomFieldEntity::Vendor);

        $sections = [
            Section::make(__('Identitas perusahaan'))->columns(2)
                ->description($identityLocked ? __('Sudah diverifikasi. Hubungi tim pengadaan untuk mengubahnya.') : null)
                ->schema([
                    TextInput::make('name')->label(__('Nama perusahaan'))->required()->maxLength(255)->disabled($identityLocked),
                    Select::make('categories')->label(__('Bidang usaha'))->multiple()->searchable()->disabled($identityLocked)
                        ->options(fn (?Vendor $record): array => self::categoryOptions($record)),
                    TextInput::make('npwp')->label('NPWP')->maxLength(25)->disabled($identityLocked)->helperText(__('15 atau 16 angka.')),
                    TextInput::make('nib')->label('NIB')->maxLength(20)->disabled($identityLocked)->helperText(__('13 angka.')),
                ]),
            Section::make(__('Alamat dan kontak perusahaan'))->columns(2)->schema([
                Textarea::make('address')->label(__('Alamat'))->rows(2)->maxLength(500)->columnSpanFull(),
                TextInput::make('city')->label(__('Kota'))->maxLength(100),
                TextInput::make('province')->label(__('Provinsi'))->maxLength(100),
                TextInput::make('postal_code')->label(__('Kode pos'))->maxLength(5),
                TextInput::make('phone')->label(__('Telepon'))->tel()->maxLength(30),
                TextInput::make('email')->label(__('Email perusahaan'))->email()->maxLength(255),
                TextInput::make('website')->label(__('Situs web'))->url()->maxLength(255)->placeholder('https://'),
            ]),
        ];

        if ($customFields !== []) {
            $sections[] = Section::make(__('Informasi tambahan'))->columns(2)->schema($customFields);
        }

        return $sections;
    }

    /**
     * Data di luar kolom tabel yang dibutuhkan formulir.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(Vendor $vendor, array $data): array
    {
        return [
            ...$data,
            'categories' => $vendor->categories()->pluck('categories.id')->all(),
            'custom_fields' => $vendor->customFields(),
        ];
    }

    public static function upload(string $label): FileUpload
    {
        return FileUpload::make('file')->label($label)->required()->storeFiles(false)
            ->acceptedFileTypes(array_map(fn (FileType $type): string => $type->mime(), FileType::cases()))
            ->maxSize(app(Settings::class)->integer('files.max_upload_mb') * 1024)
            ->helperText(__('PDF, JPG, PNG, DOCX, atau XLSX. Maksimal :max MB.', ['max' => app(Settings::class)->integer('files.max_upload_mb')]))
            ->columnSpanFull();
    }

    /** @return array<int, string> */
    private static function categoryOptions(?Vendor $record): array
    {
        return Category::query()
            ->where('is_active', true)
            ->when($record, fn (Builder $query) => $query->orWhereIn('id', $record->categories()->select('categories.id')))
            ->orderBy('name')->pluck('name', 'id')->all();
    }
}
