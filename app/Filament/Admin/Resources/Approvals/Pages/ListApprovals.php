<?php

namespace App\Filament\Admin\Resources\Approvals\Pages;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Approval\ApprovalInbox;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListApprovals extends ListRecords
{
    protected static string $resource = ApprovalResource::class;

    public function getTabs(): array
    {
        $user = auth()->user();
        $canViewAll = $user->checkPermissionTo(Permission::ApprovalsViewAll->value, 'web');

        return [
            'inbox' => Tab::make(__('Menunggu saya'))->badge(ApprovalResource::getNavigationBadge())
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('id', app(ApprovalInbox::class)->pendingFor($user)->select('request_id'))),
            'decided' => Tab::make(__('Riwayat keputusan saya'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('steps', fn (Builder $step) => $step
                    ->where(fn (Builder $own) => $own->where('acted_by', $user->id)->orWhere('on_behalf_of_id', $user->id)))),
            'submitted' => Tab::make(__('Diajukan saya'))->modifyQueryUsing(fn (Builder $query) => $query->where('submitted_by', $user->id)),
            ...($canViewAll ? ['all' => Tab::make(__('Semua'))] : []),
        ];
    }
}
