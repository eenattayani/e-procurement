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
    case VendorsLiftBlacklist = 'vendors.lift_blacklist';
    case ApprovalsViewAll = 'approvals.view_all';
    case BudgetsView = 'budgets.view';
    case BudgetsViewAll = 'budgets.view_all';
    case BudgetsManage = 'budgets.manage';
    case PlansView = 'plans.view';
    case PlansViewAll = 'plans.view_all';
    case PlansManage = 'plans.manage';
    case RequisitionsView = 'requisitions.view';
    case RequisitionsViewAll = 'requisitions.view_all';
    case RequisitionsCreate = 'requisitions.create';
    case RequisitionsProcess = 'requisitions.process';
    case SourcingView = 'sourcing.view';
    case SourcingManage = 'sourcing.manage';
    case EvaluationScore = 'evaluation.score';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case ContractsView = 'contracts.view';
    case ContractsManage = 'contracts.manage';
    case ContractsTerminate = 'contracts.terminate';
    case ReceiptsView = 'receipts.view';
    case ReceiptsManage = 'receipts.manage';
    case InvoicesView = 'invoices.view';
    case InvoicesVerify = 'invoices.verify';
    case InvoicesPay = 'invoices.pay';
    case PerformanceView = 'performance.view';
    case PerformanceManage = 'performance.manage';
    case ApiTokensCreate = 'api_tokens.create';
    case ApiTokensManage = 'api_tokens.manage';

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
            self::VendorsLiftBlacklist => __('Mencabut blacklist vendor'),
            self::ApprovalsViewAll => __('Melihat semua riwayat persetujuan'),
            self::BudgetsView => __('Melihat anggaran divisi sendiri'),
            self::BudgetsViewAll => __('Melihat anggaran semua divisi'),
            self::BudgetsManage => __('Mengelola alokasi anggaran'),
            self::PlansView => __('Melihat rencana divisi sendiri'),
            self::PlansViewAll => __('Melihat rencana semua divisi'),
            self::PlansManage => __('Menyusun rencana divisi sendiri'),
            self::RequisitionsView => __('Melihat PR divisi sendiri'),
            self::RequisitionsViewAll => __('Melihat PR semua divisi'),
            self::RequisitionsCreate => __('Membuat PR untuk divisi sendiri'),
            self::RequisitionsProcess => __('Mengusulkan metode, membatalkan PR yang disetujui, dan menutup sisa PR'),
            self::SourcingView => __('Melihat semua paket RFQ'),
            self::SourcingManage => __('Mengelola RFQ, membuka penawaran, dan mengusulkan pemenang'),
            self::EvaluationScore => __('Menilai penawaran pada paket yang ditugaskan'),
            self::OrdersView => __('Melihat semua PO'),
            self::OrdersManage => __('Mencatat penawaran langsung dan mengelola PO'),
            self::ContractsView => __('Melihat semua kontrak'),
            self::ContractsManage => __('Menyusun kontrak, addendum, dan jaminannya'),
            self::ContractsTerminate => __('Menghentikan kontrak'),
            self::ReceiptsView => __('Melihat semua penerimaan'),
            self::ReceiptsManage => __('Mencatat, memeriksa, dan mengesahkan penerimaan'),
            self::InvoicesView => __('Melihat semua invoice dan umur utang'),
            self::InvoicesVerify => __('Memeriksa invoice dan mengajukan persetujuannya'),
            self::InvoicesPay => __('Mencatat pembayaran invoice'),
            self::PerformanceView => __('Melihat penilaian kinerja vendor'),
            self::PerformanceManage => __('Menilai kinerja vendor'),
            self::ApiTokensCreate => __('Membuat token API untuk akun sendiri'),
            self::ApiTokensManage => __('Melihat dan mencabut semua token API'),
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
            self::VendorsLiftBlacklist => [RoleName::ProcurementManager],
            self::ApprovalsViewAll => [RoleName::Auditor],
            self::BudgetsView, self::PlansView, self::PlansManage, self::RequisitionsView, self::RequisitionsCreate => [RoleName::Requester, RoleName::DivisionHead],
            self::BudgetsViewAll, self::PlansViewAll, self::RequisitionsViewAll => [RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Finance, RoleName::Management, RoleName::Auditor],
            self::BudgetsManage => [RoleName::Finance],
            self::RequisitionsProcess, self::SourcingManage, self::OrdersManage => [RoleName::ProcurementOfficer, RoleName::ProcurementManager],
            self::SourcingView => [RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Management, RoleName::Auditor],
            self::EvaluationScore => [RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::TenderCommittee],
            self::OrdersView => [RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Finance, RoleName::Warehouse, RoleName::Management, RoleName::Auditor],
            self::VendorsView => [RoleName::SuperAdmin, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::TenderCommittee, RoleName::Finance, RoleName::Legal, RoleName::Management, RoleName::Auditor],
            self::ContractsView => [RoleName::Legal, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Finance, RoleName::Management, RoleName::Auditor],
            self::ContractsManage => [RoleName::Legal, RoleName::ProcurementOfficer],
            self::ContractsTerminate => [RoleName::Legal],
            self::ReceiptsView => [RoleName::Warehouse, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Finance, RoleName::Management, RoleName::Auditor],
            self::ReceiptsManage => [RoleName::Warehouse],
            self::InvoicesView => [RoleName::Finance, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Management, RoleName::Auditor],
            self::InvoicesVerify => [RoleName::Finance],
            self::InvoicesPay => [RoleName::Finance],
            self::PerformanceView => [RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Management, RoleName::Auditor],
            self::PerformanceManage => [RoleName::ProcurementOfficer, RoleName::ProcurementManager],
            self::ApiTokensCreate => [RoleName::SuperAdmin, RoleName::Finance],
            self::ApiTokensManage => [RoleName::SuperAdmin],
        };
    }
}
