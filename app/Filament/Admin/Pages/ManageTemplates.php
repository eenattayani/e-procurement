<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Concerns\RunsActions;
use App\Support\Templates\DocumentTemplate;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class ManageTemplates extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?string $slug = 'templates';

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', DocumentTemplate::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Template email dan PDF');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Template email dan PDF');
    }

    public function content(Schema $schema): Schema
    {
        $active = DocumentTemplate::query()->where('is_active', true)->get()->keyBy(fn (DocumentTemplate $template): string => $template->code->value);

        return $schema->components(array_map(fn (TemplateCode $code): Section => Section::make($code->label())
            ->description($active->has($code->value) ? __('Versi :version', ['version' => $active[$code->value]->version]) : __('Bawaan'))
            ->headerActions([$this->editTemplateAction()->arguments(['code' => $code->value])])
            ->schema([Text::make($active[$code->value]->subject ?? $code->defaultSubject())]), TemplateCode::cases()));
    }

    public function editTemplateAction(): Action
    {
        return Action::make('editTemplate')
            ->label(__('Ubah'))
            ->visible(fn (): bool => Gate::allows('create', DocumentTemplate::class))
            ->modalHeading(fn (array $arguments): string => TemplateCode::from($arguments['code'])->label())
            ->modalDescription(fn (array $arguments): string => __('Placeholder:').' '.implode(', ', array_map(
                fn (string $name): string => '{{ '.$name.' }}',
                array_keys(TemplateCode::from($arguments['code'])->placeholders()),
            )))
            ->schema([
                TextInput::make('subject')->label(fn (Action $action): string => TemplateCode::tryFrom((string) ($action->getArguments()['code'] ?? ''))?->channel() === 'pdf' ? __('Judul') : __('Subjek'))->required()->maxLength(200),
                Textarea::make('body')->label(__('Isi'))->required()->rows(12)->maxLength(5000),
            ])
            ->fillForm(function (array $arguments): array {
                $code = TemplateCode::from($arguments['code']);
                $template = DocumentTemplate::query()->where(['code' => $code, 'channel' => $code->channel(), 'is_active' => true])->first();

                return ['subject' => $template->subject ?? $code->defaultSubject(), 'body' => $template->body ?? $code->defaultBody()];
            })
            ->action(function (array $arguments, array $data): void {
                $this->runAction(
                    fn () => app(SaveTemplate::class)->execute(auth()->user(), TemplateCode::from($arguments['code']), $data),
                    'mountedActions.0.data',
                );
                Notification::make()->success()->title(__('Template disimpan'))->send();
            });
    }
}
