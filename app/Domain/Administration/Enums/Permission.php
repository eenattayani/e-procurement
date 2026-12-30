<?php

namespace App\Domain\Administration\Enums;

enum Permission: string
{
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';
    case DivisionsView = 'divisions.view';
    case DivisionsManage = 'divisions.manage';
    case ConfigurationView = 'configuration.view';
    case ConfigurationManage = 'configuration.manage';
    case AuditView = 'audit.view';
    case VendorsView = 'vendors.view';
    case VendorsManage = 'vendors.manage';
    case VendorsVerify = 'vendors.verify';
    case VendorsViewBank = 'vendors.view_bank';
    case VendorsVerifyBank = 'vendors.verify_bank';
    case MasterView = 'master.view';
    case MasterManage = 'master.manage';

    public function label(): string
    {
        return match ($this) {
            self::UsersView => __('Melihat pengguna'),
            self::UsersManage => __('Mengelola pengguna'),
            self::RolesView => __('Melihat peran dan izin'),
            self::RolesManage => __('Mengelola peran dan izin'),
            self::DivisionsView => __('Melihat divisi'),
            self::DivisionsManage => __('Mengelola divisi'),
            self::ConfigurationView => __('Melihat konfigurasi sistem'),
            self::ConfigurationManage => __('Mengelola konfigurasi sistem'),
            self::AuditView => __('Melihat audit trail dan log login'),
            self::VendorsView => __('Melihat vendor'),
            self::VendorsManage => __('Mengelola vendor'),
            self::VendorsVerify => __('Memverifikasi dokumen dan mengaktifkan vendor'),
            self::VendorsViewBank => __('Melihat nomor dan bukti rekening vendor'),
            self::VendorsVerifyBank => __('Memverifikasi rekening vendor'),
            self::MasterView => __('Melihat master data'),
            self::MasterManage => __('Mengelola master data'),
        };
    }

    /** @return list<RoleName> Peran bawaan yang mendapat izin ini saat pertama dipasang. */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::UsersManage, self::RolesManage, self::DivisionsManage, self::ConfigurationManage => [RoleName::SuperAdmin],
            self::UsersView, self::RolesView, self::DivisionsView, self::ConfigurationView, self::AuditView => [RoleName::SuperAdmin, RoleName::Auditor],
            self::MasterManage => [RoleName::SuperAdmin],
            self::MasterView => RoleName::cases(),
            self::VendorsViewBank => [RoleName::Finance, RoleName::Auditor],
            self::VendorsVerifyBank => [RoleName::Finance],
            self::VendorsManage, self::VendorsVerify => [RoleName::ProcurementOfficer, RoleName::ProcurementManager],
            self::VendorsView => [RoleName::SuperAdmin, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::TenderCommittee, RoleName::Finance, RoleName::Legal, RoleName::Management, RoleName::Auditor],
        };
    }
}
