<?php

namespace App\Domain\Integration\Enums;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;

/** Cakupan token. Token hanya mempersempit hak: izin pemilik akunnya tetap diperiksa di setiap permintaan. */
enum ApiScope: string
{
    case VendorsRead = 'vendors.read';
    case RequisitionsRead = 'requisitions.read';
    case OrdersRead = 'orders.read';
    case ContractsRead = 'contracts.read';
    case ReceiptsRead = 'receipts.read';
    case InvoicesRead = 'invoices.read';
    case ItemsRead = 'items.read';
    case BudgetsRead = 'budgets.read';
    case ItemsWrite = 'items.write';
    case BudgetsWrite = 'budgets.write';
    case PaymentsWrite = 'payments.write';

    public function label(): string
    {
        return match ($this) {
            self::VendorsRead => __('Membaca vendor'),
            self::RequisitionsRead => __('Membaca PR'),
            self::OrdersRead => __('Membaca PO'),
            self::ContractsRead => __('Membaca kontrak'),
            self::ReceiptsRead => __('Membaca penerimaan'),
            self::InvoicesRead => __('Membaca invoice'),
            self::ItemsRead => __('Membaca master barang dan jasa'),
            self::BudgetsRead => __('Membaca anggaran'),
            self::ItemsWrite => __('Menulis master barang dan jasa'),
            self::BudgetsWrite => __('Menulis alokasi anggaran'),
            self::PaymentsWrite => __('Mencatat pembayaran invoice'),
        };
    }

    /** @return list<Permission> Cukup salah satunya */
    public function permissions(): array
    {
        return match ($this) {
            self::VendorsRead => [Permission::VendorsView],
            self::RequisitionsRead => [Permission::RequisitionsView, Permission::RequisitionsViewAll],
            self::OrdersRead => [Permission::OrdersView],
            self::ContractsRead => [Permission::ContractsView],
            self::ReceiptsRead => [Permission::ReceiptsView],
            self::InvoicesRead => [Permission::InvoicesView],
            self::ItemsRead => [Permission::MasterView],
            self::BudgetsRead => [Permission::BudgetsView, Permission::BudgetsViewAll],
            self::ItemsWrite => [Permission::MasterManage],
            self::BudgetsWrite => [Permission::BudgetsManage],
            self::PaymentsWrite => [Permission::InvoicesPay],
        };
    }

    public function isAvailableTo(User $user): bool
    {
        foreach ($this->permissions() as $permission) {
            if ($user->checkPermissionTo($permission->value, 'web')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    public static function optionsFor(User $user): array
    {
        $options = [];

        foreach (self::cases() as $scope) {
            if ($scope->isAvailableTo($user)) {
                $options[$scope->value] = $scope->label();
            }
        }

        return $options;
    }
}
