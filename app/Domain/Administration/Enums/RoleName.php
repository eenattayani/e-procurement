<?php

namespace App\Domain\Administration\Enums;

/** Peran bawaan (PRD 2). Klien dapat menambah peran lain dari layar admin. */
enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case Requester = 'requester';
    case DivisionHead = 'division_head';
    case ProcurementOfficer = 'procurement_officer';
    case ProcurementManager = 'procurement_manager';
    case TenderCommittee = 'tender_committee';
    case Finance = 'finance';
    case Warehouse = 'warehouse';
    case Legal = 'legal';
    case Management = 'management';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Administrator',
            self::Requester => 'Requester',
            self::DivisionHead => 'Division Head',
            self::ProcurementOfficer => 'Procurement Officer',
            self::ProcurementManager => 'Procurement Manager',
            self::TenderCommittee => 'Tender Committee',
            self::Finance => 'Finance',
            self::Warehouse => 'Warehouse / Receiving',
            self::Legal => 'Legal',
            self::Management => 'Management',
            self::Auditor => 'Auditor',
        };
    }

    /** @return list<Permission> */
    public function defaultPermissions(): array
    {
        return array_values(array_filter(
            Permission::cases(),
            fn (Permission $permission): bool => in_array($this, $permission->defaultRoles(), true),
        ));
    }
}
