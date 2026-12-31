<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Actions\LogActivityAction;

/** Melengkapi audit dengan IP dan menyensor data rahasia sebagai lapisan terakhir. */
class RecordActivity extends LogActivityAction
{
    public const string MASK = '[disembunyikan]';

    /** Atribut permintaan berisi nama token, diisi EnsureApiAccess. */
    public const string API_ATTRIBUTE = 'api_token_name';

    private const array SENSITIVE = [
        'password', 'token', 'secret', 'recovery_codes', 'ciphertext', 'sealed', 'account_number',
    ];

    protected function transformChanges(Model $activity): void
    {
        foreach (['attribute_changes', 'properties'] as $column) {
            $value = $activity->getAttribute($column);

            if ($value instanceof Collection) {
                $activity->setAttribute($column, collect($this->mask($value->toArray())));
            }
        }

        $activity->setAttribute('on_behalf_of_id', app(AuditContext::class)->onBehalfOf());

        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $activity->setAttribute('ip_address', request()->ip());
            $activity->setAttribute('user_agent', Str::limit((string) request()->userAgent(), 490));

            if (is_string($name = request()->attributes->get(self::API_ATTRIBUTE))) {
                $activity->setAttribute('properties', collect([...($activity->getAttribute('properties')?->all() ?? []), 'via_api' => $name]));
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function mask(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && Str::contains(Str::lower($key), self::SENSITIVE)) {
                $data[$key] = $value === null ? null : self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = $this->mask($value);
            }
        }

        return $data;
    }
}
