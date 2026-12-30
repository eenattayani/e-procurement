<?php

namespace App\Filament\Admin\Approvals;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalNotifier;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Filament\Shared\Display;
use App\Support\Audit\DocumentTimeline;
use App\Support\Settings\Settings;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Bagian halaman detail yang sama untuk semua dokumen yang memakai approval. */
final class ApprovalSections
{
    /** Semua putaran, dari yang terbaru. */
    public static function steps(Model&Approvable $document): Section
    {
        return Section::make(__('Persetujuan'))->schema([
            RepeatableEntry::make('approval_steps')->label(__('Tingkat persetujuan'))->hiddenLabel()
                ->state(fn (): Collection => self::load($document))
                ->placeholder(__('Belum pernah diajukan.'))
                ->table([
                    TableColumn::make(__('Putaran')), TableColumn::make(__('Tingkat')), TableColumn::make(__('Penyetuju')),
                    TableColumn::make(__('Status')), TableColumn::make(__('Oleh')), TableColumn::make(__('Catatan')),
                ])
                ->schema([
                    TextEntry::make('request.cycle')->label(__('Putaran')),
                    TextEntry::make('sequence')->label(__('Tingkat')),
                    TextEntry::make('approver')->label(__('Penyetuju'))->state(fn (ApprovalStep $record): string => $record->approverLabel()),
                    Display::badgeEntry('status'),
                    TextEntry::make('people')->label(__('Oleh'))->state(fn (ApprovalStep $record): string => self::people($record))->placeholder('-'),
                    TextEntry::make('note')->label(__('Catatan'))->placeholder('-'),
                ]),
        ]);
    }

    /** @param list<string> $groups Awalan peristiwa audit */
    public static function timeline(Model $document, array $groups): Section
    {
        return Section::make(__('Linimasa'))->collapsible()->schema([
            View::make('filament.timeline')->viewData(['entries' => app(DocumentTimeline::class)->entries($document, $groups)]),
        ]);
    }

    /** @return Collection<int, ApprovalStep> */
    private static function load(Approvable $document): Collection
    {
        return ApprovalStep::query()
            ->with(['request', 'role', 'user', 'actor', 'principal'])
            ->whereIn('request_id', $document->approvalRequests()->select('id'))
            ->orderByDesc(ApprovalRequest::query()->select('cycle')->whereColumn('approval_requests.id', 'approval_steps.request_id'))
            ->orderBy('sequence')->get();
    }

    private static function people(ApprovalStep $step): string
    {
        $time = fn (?\DateTimeInterface $at): string => $at === null ? '' : now()->setTimestamp($at->getTimestamp())->timezone(app(Settings::class)->timezone())->format('d/m/Y H:i');

        if ($step->actor !== null) {
            $name = $step->principal === null ? $step->actor->name : __(':name atas nama :principal', ['name' => $step->actor->name, 'principal' => $step->principal->name]);

            return "{$name}, {$time($step->acted_at)}";
        }

        if ($step->status !== ApprovalStepStatus::Pending) {
            return '';
        }

        $names = app(ApprovalNotifier::class)->recipients($step)->map(fn (User $user): string => $user->name)->implode(', ');

        return __('Menunggu :names, batas :time', ['names' => $names ?: __('penyetuju'), 'time' => $time($step->due_at)]);
    }
}
