<?php

namespace App\Filament\Admin\Resources\ApiTokens\Pages;

use App\Domain\Integration\Actions\IssueApiToken;
use App\Filament\Admin\Pages\ApiDocumentation;
use App\Filament\Admin\Resources\ApiTokens\ApiTokenResource;
use App\Filament\Concerns\RunsActions;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Illuminate\Support\Facades\Gate;

class ManageApiTokens extends ManageRecords
{
    use RunsActions;

    protected static string $resource = ApiTokenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('documentation')->label(__('Dokumentasi API'))->color('gray')->url(ApiDocumentation::getUrl()),
            Action::make('issue')->label(__('Buat token'))
                ->visible(fn (): bool => Gate::allows('create', ApiTokenResource::getModel()))
                ->modalHeading(__('Buat token API'))->modalSubmitActionLabel(__('Buat token'))
                ->schema(fn (Schema $schema): Schema => ApiTokenResource::form($schema))
                ->action(function (array $data): void {
                    $token = self::runInModal(fn () => app(IssueApiToken::class)->execute(auth()->user(), $data));
                    $this->replaceMountedAction('showToken', ['token' => $token->plainTextToken]);
                }),
        ];
    }

    /** Satu-satunya saat teks token terlihat. Yang tersimpan hanya hash-nya. */
    public function showTokenAction(): Action
    {
        return Action::make('showToken')
            ->modalHeading(__('Token siap dipakai'))
            ->modalSubmitAction(false)->modalCancelActionLabel(__('Sudah saya simpan'))
            ->closeModalByClickingAway(false)
            ->schema(fn (array $arguments): array => [
                Callout::make(__('Salin sekarang'))->description(__('Token ini tidak dapat ditampilkan lagi. Simpan di tempat rahasia, bukan di email atau kode program.'))->warning(),
                Text::make($arguments['token'] ?? '')->fontFamily(FontFamily::Mono)->copyable()->copyMessage(__('Token disalin')),
            ]);
    }
}
