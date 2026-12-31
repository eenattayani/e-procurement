<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Installation\Actions\ExportProfile;
use App\Domain\Installation\Actions\ImportProfile;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Profile\ProfileFile;
use App\Domain\Installation\Profile\ProfileReport;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Concerns\RunsActions;
use App\Support\Settings\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** @property-read Schema $form */
class ManageProfile extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'configuration-profile';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array{rows: list<array<string, string>>, notes: list<string>, version: string}|null Hasil pemeriksaan terakhir */
    public ?array $preview = null;

    public static function canAccess(): bool
    {
        return Gate::allows('update', Setting::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Profil konfigurasi');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Profil konfigurasi');
    }

    public function getSubheading(): string
    {
        return __('Memindahkan konfigurasi ke instalasi lain. Berkas tidak memuat kata sandi, token, atau data transaksi. Penyetuju perorangan di matriks ditulis dengan alamat emailnya.');
    }

    public function mount(): void
    {
        $this->resetForm();
    }

    /** Hasil pemeriksaan hanya berlaku untuk berkas dan bagian yang diperiksa. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'data')) {
            $this->preview = null;
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make(__('Terapkan profil'))
                ->description(__('Data dengan kode yang sama diperbarui, dan yang tidak disebut di berkas dibiarkan. Matriks persetujuan dan kriteria kinerja diganti seluruhnya.'))
                ->schema([
                    FileUpload::make('file')->label(__('Berkas profil (.json)'))->required()->storeFiles(false)
                        ->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(ProfileFile::MAX_KILOBYTES),
                    CheckboxList::make('sections')->label(__('Bagian yang diterapkan'))->options(ProfileSection::options())->required()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->bulkToggleable()->live()
                        ->helperText(__('Identitas dan server email tidak dipilih dari awal karena biasanya berbeda di setiap perusahaan.')),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('check')
                ->footer([Actions::make([
                    Action::make('check')->label(__('Periksa berkas'))->submit('check'),
                    $this->applyAction(),
                ])]),
            Section::make(__('Yang akan berubah'))->visible(fn (): bool => $this->preview !== null)
                ->description(fn (): string => __('Dibuat dengan versi :version. Belum ada yang disimpan.', ['version' => $this->preview['version'] ?? '']))
                ->schema([
                    RepeatableEntry::make('changes')->label(__('Perubahan'))->hiddenLabel()->placeholder(__('Tidak ada perubahan. Konfigurasi sudah sama dengan isi berkas.'))
                        ->state(fn (): array => $this->preview['rows'] ?? [])
                        ->table([TableColumn::make(__('Bagian')), TableColumn::make(__('Ditambah')), TableColumn::make(__('Diubah')), TableColumn::make(__('Dihapus atau dinonaktifkan'))])
                        ->schema([
                            TextEntry::make('section')->label(__('Bagian'))->weight('bold'), TextEntry::make('added')->label(__('Ditambah'))->placeholder('-'),
                            TextEntry::make('changed')->label(__('Diubah'))->placeholder('-'), TextEntry::make('removed')->label(__('Dihapus atau dinonaktifkan'))->placeholder('-')->color('danger'),
                        ]),
                    TextEntry::make('notes')->label(__('Dilewati'))->listWithLineBreaks()->bulleted()->color('warning')
                        ->state(fn (): array => $this->preview['notes'] ?? [])->visible(fn (): bool => ($this->preview['notes'] ?? []) !== []),
                ]),
        ]);
    }

    public function check(): void
    {
        $this->preview = null;
        $report = $this->run(isPreview: true);
        $this->preview = ['rows' => $this->rows($report), 'notes' => $report->notes, 'version' => $report->appVersion];
    }

    public function applyAction(): Action
    {
        return Action::make('apply')->label(__('Terapkan'))->color('success')->requiresConfirmation()
            ->visible(fn (): bool => $this->preview !== null && $this->preview['rows'] !== [])
            ->modalDescription(__('Konfigurasi langsung berubah untuk semua pengguna. Dokumen yang sedang disetujui tetap memakai aturan lamanya. Ekspor profil saat ini lebih dulu bila ingin dapat kembali.'))
            ->action(function (): void {
                $this->run(isPreview: false);
                $this->resetForm();
                Notification::make()->success()->title(__('Profil diterapkan'))->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('Ekspor profil'))->icon(Heroicon::OutlinedArrowDownTray)
                ->modalDescription(__('Matriks yang menunjuk pengguna tertentu memuat alamat emailnya.'))->modalSubmitActionLabel(__('Unduh'))
                ->schema([
                    CheckboxList::make('sections')->label(__('Bagian'))->options(ProfileSection::options())->default(array_keys(ProfileSection::options()))->required()->columns(['default' => 1, 'sm' => 2])->bulkToggleable(),
                ])
                ->action(function (array $data): StreamedResponse {
                    $json = self::runInModal(fn (): string => app(ExportProfile::class)->execute(auth()->user(), array_map(ProfileSection::from(...), array_values($data['sections']))));

                    return response()->streamDownload(function () use ($json): void {
                        echo $json;
                    }, 'profil-konfigurasi-'.now()->format('Ymd-His').'.json', ['Content-Type' => 'application/json']);
                }),
        ];
    }

    private function run(bool $isPreview): ProfileReport
    {
        $state = $this->form->getState();
        $file = $state['file'];

        return self::runAction(function () use ($file, $state, $isPreview): ProfileReport {
            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['file' => __('Pilih berkas profil lebih dulu.')]);
            }

            return app(ImportProfile::class)->execute(auth()->user(), (string) $file->get(), array_map(ProfileSection::from(...), array_values($state['sections'])), $isPreview);
        });
    }

    /** @return list<array<string, string>> */
    private function rows(ProfileReport $report): array
    {
        $rows = [];

        foreach ($report->changes as $section => $change) {
            if (array_filter($change) !== []) {
                $rows[] = ['section' => ProfileSection::from($section)->label(), ...array_map($this->names(...), $change)];
            }
        }

        return $rows;
    }

    /** @param list<string> $names */
    private function names(array $names): string
    {
        $shown = implode(', ', array_slice($names, 0, 12));

        return count($names) > 12 ? __(':names, dan :count lainnya', ['names' => $shown, 'count' => count($names) - 12]) : $shown;
    }

    private function resetForm(): void
    {
        $this->preview = null;
        $this->form->fill(['file' => null, 'sections' => array_column(array_filter(ProfileSection::cases(), fn (ProfileSection $section): bool => $section->isShared()), 'value')]);
    }
}
