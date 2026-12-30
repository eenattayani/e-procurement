<?php

namespace App\Domain\Requisition;

use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
use App\Support\Settings\Settings;

/** Menentukan metode default dari nilai PR (PRD 3). Batasnya diatur di pengaturan. */
class ProcurementMethodSelector
{
    public function __construct(private readonly Settings $settings, private readonly Modules $modules) {}

    public function for(Money $amount): ProcurementMethod
    {
        $isAtMost = fn (string $key): bool => $amount->compare(Money::of($this->settings->string($key))) <= 0;

        return match (true) {
            $isAtMost('procurement.direct_max') => ProcurementMethod::Direct,
            // Tanpa modul E-Tendering, nilai besar memakai RFQ (PRD 9.1).
            $isAtMost('procurement.rfq_max'), ! $this->modules->isEnabled(Module::Tendering) => ProcurementMethod::Rfq,
            default => ProcurementMethod::Tender,
        };
    }

    /** @return array<string, string> Metode yang dapat dipilih saat ini. */
    public function options(?ProcurementMethod $except = null): array
    {
        $options = [];

        foreach (ProcurementMethod::cases() as $method) {
            if ($method !== $except && ($method !== ProcurementMethod::Tender || $this->modules->isEnabled(Module::Tendering))) {
                $options[$method->value] = $method->label();
            }
        }

        return $options;
    }
}
