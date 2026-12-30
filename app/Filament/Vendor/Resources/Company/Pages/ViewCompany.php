<?php

namespace App\Filament\Vendor\Resources\Company\Pages;

use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Models\Vendor;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\RefreshesVendor;
use App\Filament\Vendor\Resources\Company\CompanyResource;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewCompany extends ViewRecord
{
    use RefreshesVendor;
    use RunsActions;

    protected static string $resource = CompanyResource::class;

    public function mount(int|string|null $record = null): void
    {
        parent::mount(CompanyResource::currentVendor()->id);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getRecordTitle();
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit')->label(__('Ajukan verifikasi'))->authorize('update')
                ->visible(fn (Vendor $record): bool => $record->status->isDraft())
                ->requiresConfirmation()
                ->modalDescription(__('Data akan terkunci selama diperiksa. Pastikan semuanya sudah benar.'))
                ->action(function (Vendor $record): void {
                    self::runInModal(fn () => app(SubmitVendorForVerification::class)->execute(Filament::auth()->user(), $record));

                    Notification::make()->success()->title(__('Pendaftaran diajukan'))->send();
                    $this->redirect(CompanyResource::getUrl());
                }),
            Action::make('edit')->label(__('Ubah profil'))->color('gray')->authorize('update')
                ->visible(fn (Vendor $record): bool => $record->status->acceptsVendorChanges())
                ->url(CompanyResource::getUrl('edit')),
        ];
    }
}
