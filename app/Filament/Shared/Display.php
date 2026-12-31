<?php

namespace App\Filament\Shared;

use App\Support\Enums\Badgeable;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use Closure;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;

/** Tampilan nominal dan status yang sama di semua daftar dan halaman detail. */
final class Display
{
    public static function money(string|Money|null $amount): ?string
    {
        return match (true) {
            $amount === null, $amount === '' => null,
            $amount instanceof Money => $amount->format(),
            default => Money::of($amount)->format(),
        };
    }

    public static function moneyColumn(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)->alignEnd()->placeholder('-')
            ->formatStateUsing(fn (string|Money|null $state): ?string => self::money($state));
    }

    public static function moneyEntry(string $name, string $label): TextEntry
    {
        return TextEntry::make($name)->label($label)->placeholder('-')
            ->formatStateUsing(fn (string|Money|null $state): ?string => self::money($state));
    }

    public static function badgeColumn(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)->label($label ?? __('Status'))->badge()
            ->formatStateUsing(fn (Badgeable $state): string => $state->label())->color(fn (Badgeable $state): string => $state->color());
    }

    public static function badgeEntry(string $name, ?string $label = null): TextEntry
    {
        return TextEntry::make($name)->label($label ?? __('Status'))->badge()
            ->formatStateUsing(fn (Badgeable $state): string => $state->label())->color(fn (Badgeable $state): string => $state->color());
    }

    /**
     * Daftar tautan unduh. Hak bacanya tetap diperiksa di route berkas.
     *
     * @param  Closure(mixed): iterable<PrivateFile>  $files
     */
    public static function files(string $name, Closure $files): TextEntry
    {
        return TextEntry::make($name)->label(__('Berkas'))->html()->listWithLineBreaks()->placeholder('-')->state(fn (mixed $record): array => self::fileLinks($files($record)));
    }

    /**
     * @param  iterable<PrivateFile>  $files
     * @return list<string>
     */
    public static function fileLinks(iterable $files): array
    {
        $links = [];

        foreach ($files as $file) {
            $links[] = '<a class="text-primary-600 underline" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>';
        }

        return $links;
    }
}
