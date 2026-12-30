<?php

namespace App\Filament\Shared\Vendors;

use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Domain\Vendor\VendorReadiness;
use App\Domain\Vendor\VendorTimeline;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldType;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Date;

final class VendorInfolist
{
    public static function configure(Schema $schema, bool $forVendor): Schema
    {
        /** @var Vendor $vendor */
        $vendor = $schema->getRecord();

        return $schema->columns(1)->components([
            $forVendor ? self::vendorNotice($vendor) : self::staffNotice($vendor),
            Section::make(__('Profil'))->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                TextEntry::make('number')->label(__('Nomor vendor'))->placeholder('-'),
                TextEntry::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (VendorStatus $state): string => $state->label())->color(fn (VendorStatus $state): string => $state->color()),
                TextEntry::make('is_avl')->label('AVL')->badge()->visible(! $forVendor)
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Ya') : __('Tidak'))->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextEntry::make('name')->label(__('Nama perusahaan')),
                TextEntry::make('npwp')->label('NPWP')->placeholder(__('Belum diisi')),
                TextEntry::make('nib')->label('NIB')->placeholder(__('Belum diisi')),
                TextEntry::make('categories.name')->label(__('Bidang usaha'))->badge()->color('gray')->placeholder(__('Belum diisi')),
                TextEntry::make('phone')->label(__('Telepon'))->placeholder(__('Belum diisi')),
                TextEntry::make('email')->label(__('Email perusahaan'))->placeholder(__('Belum diisi')),
                TextEntry::make('website')->label(__('Situs web'))->placeholder('-'),
                TextEntry::make('address')->label(__('Alamat'))->columnSpan(['sm' => 2])->placeholder(__('Belum diisi'))
                    ->state(fn (Vendor $record): string => implode(', ', array_filter([$record->address, $record->city, $record->province, $record->postal_code]))),
                ...self::customFields($vendor),
            ]),
            Section::make(__('Linimasa'))->collapsible()->collapsed(! $forVendor)->schema([
                View::make('filament.timeline')->viewData(['entries' => app(VendorTimeline::class)->entries($vendor, $forVendor)]),
            ]),
        ]);
    }

    public static function vendorNotice(Vendor $vendor): Callout
    {
        return match ($vendor->status) {
            VendorStatus::Registered, VendorStatus::Revision => self::draftNotice($vendor),
            VendorStatus::Verification => Callout::make(__('Pendaftaran sedang diperiksa'))->info()
                ->description(__('Data terkunci sampai pemeriksaan selesai. Hasilnya dikirim lewat email.')),
            VendorStatus::Active => self::activeNotice($vendor),
            VendorStatus::Inactive => Callout::make(__('Vendor nonaktif'))->warning()
                ->description(__('Perusahaan Anda belum dapat diundang. Perbarui dokumen yang diperlukan, lalu hubungi tim pengadaan.')),
            VendorStatus::Blacklisted => Callout::make(__('Vendor tidak dapat mengikuti pengadaan'))->danger()
                ->description(__('Hubungi tim pengadaan untuk informasi lebih lanjut.')),
        };
    }

    private static function draftNotice(Vendor $vendor): Callout
    {
        $missing = app(VendorReadiness::class)->missingForSubmission($vendor);
        $heading = $vendor->status === VendorStatus::Revision
            ? __('Perlu diperbaiki: :note', ['note' => $vendor->revision_note])
            : __('Lengkapi pendaftaran');

        return Callout::make($heading)->warning()->description($missing === []
            ? __('Data sudah lengkap. Klik "Ajukan verifikasi" untuk mengirimkannya.')
            : __('Yang belum lengkap: :items.', ['items' => implode(', ', $missing)]));
    }

    private static function activeNotice(Vendor $vendor): Callout
    {
        $problems = app(VendorEligibility::class)->reasons($vendor);

        return $problems === []
            ? Callout::make(__('Vendor aktif'))->success()->description(__('Perusahaan Anda dapat diundang dalam pengadaan.'))
            : Callout::make(__('Belum dapat diundang'))->danger()->description(implode(' ', $problems));
    }

    private static function staffNotice(Vendor $vendor): Callout
    {
        if ($vendor->status->isDraft()) {
            $missing = app(VendorReadiness::class)->missingForSubmission($vendor);

            return Callout::make(__('Pendaftaran belum diajukan'))->info()->description($missing === []
                ? __('Data sudah lengkap.')
                : __('Yang belum lengkap: :items.', ['items' => implode(', ', $missing)]));
        }

        if ($vendor->status === VendorStatus::Verification) {
            $missing = app(VendorReadiness::class)->missingForActivation($vendor);

            return Callout::make(__('Menunggu pemeriksaan'))->status($missing === [] ? 'success' : 'warning')->description($missing === []
                ? __('Semua dokumen dan rekening sudah diverifikasi. Vendor dapat diaktifkan.')
                : implode(' ', $missing));
        }

        $reasons = app(VendorEligibility::class)->reasons($vendor);

        return $reasons === []
            ? Callout::make(__('Layak diundang dan menerima PO'))->success()
            : Callout::make(__('Tidak dapat diundang atau menerima PO baru'))->danger()->description(implode(' ', $reasons));
    }

    /** @return list<TextEntry> */
    private static function customFields(Vendor $vendor): array
    {
        $values = $vendor->customFields();

        return CustomFieldDefinition::query()->activeFor(CustomFieldEntity::Vendor)->get()
            ->map(function (CustomFieldDefinition $field) use ($values): TextEntry {
                $value = $values[$field->key] ?? null;

                return TextEntry::make("custom_{$field->key}")->label($field->label)->placeholder('-')->state(match (true) {
                    blank($value) => null,
                    $field->type === CustomFieldType::Checkbox => $value === true ? __('Ya') : __('Tidak'),
                    $field->type === CustomFieldType::Date => Date::parse((string) $value)->format('d/m/Y'),
                    default => (string) $value,
                });
            })
            ->values()->all();
    }
}
