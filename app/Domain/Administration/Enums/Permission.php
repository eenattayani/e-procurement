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
        };
    }

    /** @return list<RoleName> Peran bawaan yang mendapat izin ini saat pertama dipasang. */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::UsersManage, self::RolesManage, self::DivisionsManage, self::ConfigurationManage => [RoleName::SuperAdmin],
            self::UsersView, self::RolesView, self::DivisionsView, self::ConfigurationView, self::AuditView => [RoleName::SuperAdmin, RoleName::Auditor],
            self::VendorsManage => [RoleName::ProcurementOfficer, RoleName::ProcurementManager],
            self::VendorsView => [RoleName::SuperAdmin, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::TenderCommittee, RoleName::Finance, RoleName::Legal, RoleName::Management, RoleName::Auditor],
        };
    }
}
