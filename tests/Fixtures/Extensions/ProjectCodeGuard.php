<?php

namespace Tests\Fixtures\Extensions;

use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Extensions\StatusChange;
use App\Support\Extensions\TransitionGuard;
use App\Support\Settings\Settings;

class ProjectCodeGuard implements TransitionGuard
{
    public function __construct(private readonly Settings $settings) {}

    public function check(StatusChange $change): void
    {
        $isMissing = $change->document instanceof PurchaseRequisition && $change->to === 'submitted' && ! str_starts_with($change->document->title, 'PRJ-');

        if ($isMissing && $this->settings->boolean('sample.require_project')) {
            throw new BusinessRuleException('Judul PR harus diawali kode proyek.');
        }
    }
}
