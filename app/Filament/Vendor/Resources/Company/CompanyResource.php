<?php

namespace App\Filament\Vendor\Resources\Company;

use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Shared\Vendors\RelationManagers\AccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\BankAccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\ContactsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\DocumentsRelationManager;
use App\Filament\Shared\Vendors\VendorForm;
use App\Filament\Shared\Vendors\VendorInfolist;
use App\Filament\Vendor\Resources\Company\Pages\EditCompany;
use App\Filament\Vendor\Resources\Company\Pages\ViewCompany;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** Profil perusahaan milik akun yang masuk. URL tidak memuat ID, sehingga tidak ada ID yang dapat ditebak. */
class CompanyResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static ?string $slug = 'company';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('perusahaan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Profil perusahaan');
    }

    public static function canAccess(): bool
    {
        return self::account() !== null;
    }

    /** @return Builder<Vendor> */
    public static function getEloquentQuery(): Builder
    {
        return Vendor::query()->whereKey(self::account()?->vendor_id);
    }

    public static function currentVendor(): Vendor
    {
        return self::getEloquentQuery()->firstOrFail();
    }

    public static function form(Schema $schema): Schema
    {
        /** @var Vendor $vendor */
        $vendor = $schema->getRecord();

        return $schema->columns(1)->components(VendorForm::components(identityLocked: ! $vendor->status->isDraft()));
    }

    public static function infolist(Schema $schema): Schema
    {
        return VendorInfolist::configure($schema, forVendor: true);
    }

    public static function getRelations(): array
    {
        return [
            DocumentsRelationManager::class,
            BankAccountsRelationManager::class,
            ContactsRelationManager::class,
            AccountsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ViewCompany::route('/'), 'edit' => EditCompany::route('/edit')];
    }

    private static function account(): ?VendorUser
    {
        $user = Filament::auth()->user();

        return $user instanceof VendorUser && $user->is_active ? $user : null;
    }
}
