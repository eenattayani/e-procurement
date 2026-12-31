<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Shared\Display;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Keikutsertaan di RFQ dan tender. Sengaja tidak menampilkan apakah vendor sudah menawar, karena itu tersegel (PRD 4.6). */
class ParticipationsRelationManager extends RelationManager
{
    protected static string $relationship = 'participations';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Riwayat RFQ dan tender');
    }

    public function table(Table $table): Table
    {
        /** @var User $user */
        $user = auth()->user();
        $withTenders = app(Modules::class)->isEnabled(Module::Tendering);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('package')
                ->whereHas('package', fn (Builder $package) => $package->scopes(['visibleTo' => [$user]])->unless($withTenders, fn (Builder $rfq) => $rfq->where('type', SourcingType::Rfq)))
                ->addSelect(['won' => Award::query()->selectRaw('COUNT(*)')->whereColumn('awards.package_id', 'sourcing_participants.package_id')
                    ->whereColumn('awards.vendor_id', 'sourcing_participants.vendor_id')->where('status', AwardStatus::Approved)]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('package.number')->label(__('Nomor'))->color('primary')->url(fn (SourcingParticipant $record): ?string => $record->package === null ? null : self::packageUrl($record->package)),
                TextColumn::make('package.type')->label(__('Jenis'))->formatStateUsing(fn (SourcingType $state): string => $state->label()),
                TextColumn::make('package.title')->label(__('Judul'))->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('created_at')->label(__('Diikutsertakan'))->date('d/m/Y')->sortable(),
                Display::badgeColumn('package.status', __('Status paket')),
                TextColumn::make('won')->label(__('Hasil'))->badge()->state(fn (SourcingParticipant $record): string => (int) $record->getAttribute('won') > 0 ? __('Menang') : '-')
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'success'),
            ])
            ->emptyStateHeading(__('Vendor ini belum pernah diundang atau mendaftar'));
    }

    private static function packageUrl(SourcingPackage $package): string
    {
        return $package->isTender() ? TenderResource::getUrl('view', ['record' => $package]) : SourcingResource::getUrl('view', ['record' => $package]);
    }
}
