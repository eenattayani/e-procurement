<?php

namespace App\Filament\Shared;

use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractTerm;
use App\Support\Money\Quantity;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/** Bagian kontrak yang sama di panel internal dan portal vendor. */
final class ContractSections
{
    public static function terms(Contract $contract): Section
    {
        return Section::make(__('Termin'))->schema([
            RepeatableEntry::make('term_rows')->hiddenLabel()->state(fn () => $contract->terms()->get())
                ->table([TableColumn::make(__('No.')), TableColumn::make(__('Termin')), TableColumn::make(__('Persentase')), TableColumn::make(__('Nominal')), TableColumn::make(__('Status'))])
                ->schema([
                    TextEntry::make('sequence')->label(__('No.')), TextEntry::make('name')->label(__('Termin')),
                    TextEntry::make('percentage')->label(__('Persentase'))->formatStateUsing(fn (ContractTerm $record): string => Quantity::format($record->percentage).'%'),
                    Display::moneyEntry('amount', __('Nominal')), Display::badgeEntry('status'),
                ]),
        ]);
    }
}
