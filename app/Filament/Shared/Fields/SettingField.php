<?php

namespace App\Filament\Shared\Fields;

use App\Http\Controllers\BrandingController;
use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingType;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** Isian sebuah pengaturan menurut tipenya. Dipakai menu Pengaturan dan wizard instalasi. */
final class SettingField
{
    public static function make(SettingDefinition $definition): Field
    {
        $name = $definition->field();

        $component = match ($definition->type) {
            SettingType::String => TextInput::make($name),
            SettingType::Text => Textarea::make($name)->rows(3),
            SettingType::Integer => TextInput::make($name)->integer(),
            SettingType::Money => MoneyInput::make($name),
            SettingType::Boolean => Toggle::make($name),
            SettingType::Color => ColorPicker::make($name),
            SettingType::Select => Select::make($name)->options($definition->optionList())->searchable()->selectablePlaceholder(false),
            SettingType::MultiSelect => Select::make($name)->multiple()->options($definition->optionList()),
            SettingType::Secret => TextInput::make($name)->password()->autocomplete('new-password'),
            SettingType::Image => FileUpload::make($name)->storeFiles(false)->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048),
        };

        return $component
            ->label($definition->label)
            ->helperText($definition->type === SettingType::Image ? self::imageHelp($definition) : $definition->help)
            ->required($definition->isRequired());
    }

    private static function imageHelp(SettingDefinition $definition): string|Htmlable|null
    {
        $url = BrandingController::url(str_replace('identity.', '', $definition->key));

        return $url === null ? $definition->help : new HtmlString(
            '<img src="'.e($url).'" alt="'.e($definition->label).'" style="max-height:3rem">'.e(__('Terpasang saat ini. Unggah gambar baru untuk mengganti.')),
        );
    }
}
