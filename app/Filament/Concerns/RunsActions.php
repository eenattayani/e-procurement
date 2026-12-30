<?php

namespace App\Filament\Concerns;

use App\Support\Exceptions\BusinessRuleException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Menjalankan Action domain dan menerjemahkan penolakannya menjadi pesan di layar. */
trait RunsActions
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected static function runAction(Closure $callback, string $statePath = 'data'): mixed
    {
        try {
            return $callback();
        } catch (BusinessRuleException $exception) {
            Notification::make()->danger()->title(__('Tidak dapat diproses'))->body(e($exception->getMessage()))->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(Arr::mapWithKeys(
                $exception->errors(),
                fn (array $messages, string $key): array => ["{$statePath}.{$key}" => $messages],
            ));
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected static function runInModal(Closure $callback): mixed
    {
        return static::runAction($callback, 'mountedActions.0.data');
    }
}
