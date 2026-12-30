<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorContact;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Support\Facades\Validator;

class SaveVendorContact extends VendorAction
{
    /** @param array<string, mixed> $data */
    public function execute(User|VendorUser $actor, Vendor $vendor, array $data, ?VendorContact $contact = null): VendorContact
    {
        $this->authorize($actor, 'update', $vendor);

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'regex:/^[0-9+() \-]{6,30}$/'],
        ], ['phone.regex' => __('Nomor telepon tidak valid.')], [
            'name' => __('Nama'), 'position' => __('Jabatan'), 'email' => __('Email'), 'phone' => __('Telepon'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $vendor, $validated, $contact): VendorContact {
            $vendor = $this->lock($vendor);
            $this->ensureEditable($actor, $vendor);

            // Pencarian lewat relasi menolak kontak milik vendor lain.
            $contact = $contact === null ? $vendor->contacts()->make() : $vendor->contacts()->findOrFail($contact->id);
            $contact->fill($validated)->save();

            return $contact;
        });
    }
}
