<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Support\Backup\BackupHistory;
use App\Support\Backup\BackupRun;
use App\Support\Settings\Setting;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use UnitEnum;

/** Hanya menampilkan hasil skrip backup. Backup dan restore dijalankan di server (PRD M16, K-28). */
class BackupStatus extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Supervision;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'backup-status';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Setting::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Status backup');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Status backup');
    }

    public function content(Schema $schema): Schema
    {
        $history = app(BackupHistory::class);
        $runs = $history->runs();
        $problem = $history->problem();
        $last = $history->lastSuccess();
        $timezone = app(Settings::class)->timezone();
        $rows = array_map(fn (BackupRun $run): array => [
            'time' => $run->startedAt->timezone($timezone)->format('d/m/Y H:i'), 'state' => $run->state, 'size' => $run->size === 0 ? '-' : (string) Number::fileSize($run->size, 1),
            'duration' => __(':count menit', ['count' => max(1, (int) ceil($run->startedAt->diffInMinutes($run->finishedAt)))]), 'message' => $run->message,
        ], array_slice($runs, 0, 30));

        return $schema->components([
            $problem === null
                ? Callout::make(__('Backup berjalan baik'))->success()->description(__('Terakhir berhasil :time. Cadangan disimpan :days hari.', ['time' => $last?->finishedAt->timezone($timezone)->format('d/m/Y H:i'), 'days' => $last?->keepDays]))
                : Callout::make(__('Backup perlu diperiksa'))->danger()->description($problem.($last === null || $runs[0] === $last ? '' : ' '.__('Terakhir berhasil :time.', ['time' => $last->finishedAt->timezone($timezone)->format('d/m/Y H:i')]))),
            Section::make(__('Riwayat'))->schema([
                $rows === [] ? EmptyState::make(__('Belum ada riwayat'))->description(__('Hasil setiap backup akan muncul di sini.'))->icon(Heroicon::OutlinedCircleStack)
                    : View::make('filament.backup-history')->viewData(['rows' => $rows]),
            ]),
            Section::make(__('Memulihkan data'))->schema([
                Text::make(__('Pemulihan hanya dapat dilakukan di server oleh pengelolanya, mengikuti bagian Restore di panduan instalasi. Kunci APP_KEY dan kata sandi backup harus disimpan terpisah dari cadangannya.')),
            ]),
        ]);
    }
}
