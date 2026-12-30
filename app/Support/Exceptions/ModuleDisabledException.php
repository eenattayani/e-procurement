<?php

namespace App\Support\Exceptions;

use App\Support\Modules\Module;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ModuleDisabledException extends NotFoundHttpException
{
    public function __construct(public readonly Module $module)
    {
        parent::__construct(__('Modul :module tidak aktif.', ['module' => $module->label()]));
    }
}
