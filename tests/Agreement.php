<?php

namespace Tests;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Contract\Actions\AttachContractFile;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Actions\SubmitContractAmendment;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractAmendment;

/** Langkah kontrak dengan dua orang Legal, lewat Action yang sebenarnya. */
final class Agreement
{
    public User $legal;

    public User $reviewer;

    public function __construct(public Market $market)
    {
        $this->legal = internalUser(RoleName::Legal);
        $this->reviewer = internalUser(RoleName::Legal);
    }

    /** @param array<string, mixed> $overrides */
    public function data(array $overrides = []): array
    {
        return [
            'vendor_id' => ($this->market->vendors[1] ?? $this->market->vendors[0])->vendor_id, 'title' => 'Pengadaan perangkat', 'value' => '60000000', 'starts_at' => now()->toDateString(), 'ends_at' => now()->addYear()->toDateString(),
            'description' => null, 'terms' => [['name' => 'Uang muka', 'percentage' => '30'], ['name' => 'Penyerahan', 'percentage' => '70']], 'obligations' => [], ...$overrides,
        ];
    }

    /** @param array<string, mixed> $overrides */
    public function draft(array $overrides = []): Contract
    {
        $contract = app(SaveContract::class)->execute($this->legal, $this->data($overrides));
        app(AttachContractFile::class)->execute($this->legal, $contract, pdfUpload('kontrak.pdf'));

        return $contract;
    }

    /** @param array<string, mixed> $overrides */
    public function active(array $overrides = []): Contract
    {
        $contract = app(SubmitContract::class)->execute($this->legal, $this->draft($overrides));
        decide($this->reviewer, $contract);
        decide($this->market->office->management, $contract);

        return $contract->refresh();
    }

    /** @param array<string, mixed> $data */
    public function amend(Contract $contract, array $data): ContractAmendment
    {
        return app(SubmitContractAmendment::class)->execute($this->legal, $contract, ['reason' => 'Kebutuhan bertambah', 'file' => pdfUpload('addendum.pdf'), ...$data]);
    }

    /** @param array<string, mixed> $data */
    public function amended(Contract $contract, array $data): Contract
    {
        $amendment = $this->amend($contract, $data);
        decide($this->reviewer, $amendment);
        decide($this->market->office->management, $amendment);

        return $contract->refresh();
    }
}
