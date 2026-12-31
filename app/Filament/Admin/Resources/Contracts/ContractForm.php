<?php

namespace App\Filament\Admin\Resources\Contracts;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractObligation;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\VendorEligibility;
use App\Filament\Shared\Fields\MoneyInput;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldForm;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

final class ContractForm
{
    public static function configure(Schema $schema): Schema
    {
        /** @var Contract|null $contract */
        $contract = $schema->getRecord();
        $customFields = CustomFieldForm::components(CustomFieldEntity::Contract);

        return $schema->columns(1)->components([
            Hidden::make('lock_version'),
            Section::make(__('Kontrak'))->columns(2)->schema([
                ...($contract === null ? [
                    Select::make('award_id')->label(__('Dari pemenang'))->placeholder(__('Bukan dari RFQ atau tender'))->options(self::awards())->searchable()->live()
                        ->helperText(__('Hanya pemenang yang sudah disetujui dan belum memiliki kontrak.'))
                        ->afterStateUpdated(fn (mixed $state, Set $set) => $set('value', self::awardValue($state))),
                    Select::make('vendor_id')->label(__('Vendor'))->required(fn (Get $get): bool => blank($get('award_id')))->hidden(fn (Get $get): bool => filled($get('award_id')))->searchable()
                        ->options(fn (): array => Vendor::query()->where(fn (Builder $query) => app(VendorEligibility::class)->apply($query))->orderBy('name')->pluck('name', 'id')->all()),
                ] : [TextEntry::make('vendor.name')->label(__('Vendor')), TextEntry::make('award.package.number')->label(__('Sumber'))->placeholder(__('Bukan dari RFQ atau tender'))]),
                TextInput::make('title')->label(__('Judul'))->required()->maxLength(255)->columnSpanFull(),
                MoneyInput::make('value')->label(__('Nilai kontrak'))->required()->helperText(__('Termasuk pajak, karena dibandingkan dengan total PO.'))->columnSpanFull(),
                DatePicker::make('starts_at')->label(__('Mulai'))->required(),
                DatePicker::make('ends_at')->label(__('Berakhir'))->required()->afterOrEqual('starts_at'),
                Textarea::make('description')->label(__('Uraian pekerjaan'))->rows(3)->maxLength(10000)->columnSpanFull(),
            ]),
            Section::make(__('Termin'))->description(__('Total persentase harus 100% saat diajukan. Nominalnya dihitung saat disimpan.'))->schema([
                Repeater::make('terms')->hiddenLabel()->defaultItems(1)->minItems(1)->maxItems(60)->columns(['default' => 1, 'md' => 4])->addActionLabel(__('Tambah termin'))->live(onBlur: true)->schema([
                    TextInput::make('name')->label(__('Nama termin'))->required()->maxLength(255)->columnSpan(['md' => 3]),
                    TextInput::make('percentage')->label(__('Persentase'))->required()->suffix('%')->inputMode('decimal')->maxLength(9)->live(onBlur: true)->rule('regex:/^\d{1,3}([.,]\d{1,4})?$/')
                        ->dehydrateStateUsing(fn (?string $state): string => str_replace(',', '.', (string) $state)),
                ]),
                TextEntry::make('terms_total')->label(__('Total termin'))->weight('bold')->state(fn (Get $get): string => self::total((array) $get('terms'))),
            ]),
            Section::make(__('Kewajiban vendor'))->schema([
                Repeater::make('obligations')->hiddenLabel()->defaultItems(0)->maxItems(100)->columns(['default' => 1, 'md' => 4])->addActionLabel(__('Tambah kewajiban'))->schema([
                    TextInput::make('description')->label(__('Kewajiban'))->required()->maxLength(1000)->columnSpan(['md' => 3]),
                    DatePicker::make('due_at')->label(__('Batas waktu')),
                ]),
            ]),
            ...($customFields === [] ? [] : [Section::make(__('Informasi tambahan'))->columns(2)->schema($customFields)]),
        ]);
    }

    /** @return array<string, mixed> */
    public static function fill(Contract $contract): array
    {
        return [
            ...$contract->only(['title', 'value', 'description', 'lock_version']), 'starts_at' => $contract->starts_at->toDateString(), 'ends_at' => $contract->ends_at->toDateString(),
            'terms' => $contract->terms()->get()->map(fn (ContractTerm $term): array => ['name' => $term->name, 'percentage' => Quantity::format($term->percentage)])->all(),
            'obligations' => $contract->obligations()->get()->map(fn (ContractObligation $obligation): array => ['description' => $obligation->description, 'due_at' => $obligation->due_at?->toDateString()])->all(),
            'custom_fields' => $contract->customFields(),
        ];
    }

    /** @param array<mixed> $rows Isian yang belum tentu sah */
    private static function total(array $rows): string
    {
        $sum = '0';

        foreach ($rows as $row) {
            $percentage = str_replace(',', '.', (string) (is_array($row) ? ($row['percentage'] ?? '') : ''));
            $sum = preg_match('/^\d{1,3}(\.\d{1,4})?$/', $percentage) === 1 ? Quantity::add($sum, $percentage) : $sum;
        }

        return Quantity::format($sum).'%';
    }

    /** @return array<int, string> */
    private static function awards(): array
    {
        return Award::query()->with(['vendor', 'package'])->where('status', AwardStatus::Approved)
            ->whereHas('package', fn (Builder $package) => $package->where(function (Builder $query): void {
                foreach (SourcingType::cases() as $type) {
                    $query->orWhere(fn (Builder $q) => $q->where('type', $type)->where('status', $type->orderableStatus()));
                }
            }))
            ->whereNotIn('id', Contract::query()->whereNotNull('award_id')->whereNotIn('status', [ContractStatus::Cancelled, ContractStatus::Terminated])->select('award_id'))
            ->latest('id')->get()->toBase()
            ->mapWithKeys(fn (Award $award): array => [$award->id => "{$award->package?->number} - {$award->vendor?->name} (".Money::of($award->total)->format().' '.__('sebelum pajak').')'])->all();
    }

    private static function awardValue(mixed $id): ?string
    {
        $award = blank($id) ? null : Award::query()->where('status', AwardStatus::Approved)->find((int) $id);

        return $award === null ? null : MoneyInput::display($award->total);
    }
}
