<?php

namespace App\Filament\Admin\Resources\ApprovalRules;

use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApproverType;
use App\Support\Settings\Settings;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/** Isian tingkat persetujuan. Dipakai layar matriks dan wizard instalasi. */
final class ApprovalStepsField
{
    /** @param bool $allowsUsers Wizard berjalan sebelum ada pengguna, sehingga hanya menawarkan peran */
    public static function make(bool $allowsUsers = true): Repeater
    {
        return Repeater::make('steps')->label(__('Tingkat persetujuan'))->hiddenLabel()->minItems(1)->maxItems(10)->defaultItems(1)->required()
            ->addActionLabel(__('Tambah tingkat'))->columns(3)->reorderableWithButtons()
            ->itemLabel(__('Tingkat'))->itemNumbers()
            ->schema([
                Select::make('approver_type')->label(__('Penyetuju'))->required()->live()
                    ->options(fn (Get $get): array => array_diff_key(ApproverType::options(), array_filter([
                        ApproverType::DivisionHead->value => self::type($get('../../document_type'))?->hasDivision() === false,
                        ApproverType::User->value => ! $allowsUsers,
                    ]))),
                Select::make('role_id')->label(__('Peran'))->options(fn (): array => Role::query()->orderBy('label')->pluck('label', 'id')->all())
                    ->visible(fn (Get $get): bool => $get('approver_type') === ApproverType::Role->value)->required(),
                Select::make('user_id')->label(__('Pengguna'))->searchable()
                    ->options(fn (): array => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn (Get $get): bool => $allowsUsers && $get('approver_type') === ApproverType::User->value)->required(),
                TextInput::make('sla_days')->label(__('Batas waktu (hari)'))->integer()->minValue(1)->maxValue(60)
                    ->placeholder((string) app(Settings::class)->integer('approval.sla_days')),
            ]);
    }

    public static function type(mixed $state): ?ApprovalDocumentType
    {
        return $state instanceof ApprovalDocumentType ? $state : ApprovalDocumentType::tryFrom(is_string($state) ? $state : '');
    }
}
