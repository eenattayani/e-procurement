<?php

namespace App\Domain\Integration\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Integration\Models\ApiToken;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Module;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use SensitiveParameter;

/** Membuat token untuk akun pelaku sendiri. Teks tokennya hanya ada di hasil kembalian ini. */
class IssueApiToken extends Action
{
    public const int MAX_ACTIVE = 10;

    public function __construct(private readonly Settings $settings) {}

    protected function module(): Module
    {
        return Module::RestApi;
    }

    /** @param array<string, mixed> $data */
    public function execute(User $actor, #[SensitiveParameter] array $data): NewAccessToken
    {
        $this->authorize($actor, 'create', ApiToken::class);
        $timezone = $this->settings->timezone();
        $today = now($timezone)->toDateString();
        $limit = now($timezone)->addDays($this->settings->integer('api.token_max_days'))->toDateString();

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            // Cakupan di luar izin pemilik ditolak sejak awal agar tidak diam-diam berlaku saat izinnya bertambah.
            'scopes.*' => ['string', 'distinct', Rule::in(array_keys(ApiScope::optionsFor($actor)))],
            'expires_at' => ['required', 'date_format:Y-m-d', "after:{$today}", "before_or_equal:{$limit}"],
            'current_password' => ['required', 'string'],
        ], ['scopes.*.in' => __('Cakupan ini tidak sesuai dengan izin akun Anda.')], [
            'name' => __('Nama'), 'scopes' => __('Cakupan'), 'expires_at' => __('Berlaku sampai'), 'current_password' => __('Kata sandi'),
        ])->validate();

        if (! Hash::check($validated['current_password'], $actor->password)) {
            throw ValidationException::withMessages(['current_password' => __('Kata sandi salah.')]);
        }

        return $this->transact($actor, function () use ($actor, $validated, $timezone): NewAccessToken {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);

            if ($owner->tokens()->where('expires_at', '>', now())->count() >= self::MAX_ACTIVE) {
                throw new BusinessRuleException(__('Maksimal :count token aktif per akun. Cabut token yang tidak dipakai.', ['count' => self::MAX_ACTIVE]));
            }

            $scopes = array_values($validated['scopes']);
            $token = $owner->createToken($validated['name'], $scopes, Date::parse($validated['expires_at'], $timezone)->endOfDay()->utc());
            Audit::record('api_token.created', $token->accessToken, new: ['name' => $validated['name'], 'scopes' => implode(', ', $scopes), 'expires_at' => $validated['expires_at']]);

            // Pemilik akun segera tahu bila orang lain yang membuatnya.
            $owner->notify(new TemplatedNotification(TemplateCode::ApiTokenCreated, ['integrasi' => $validated['name'], 'waktu' => now($timezone)->format('d/m/Y H:i')]));

            return $token;
        });
    }
}
