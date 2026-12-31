<?php

namespace Tests;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Actions\IssueApiToken;
use App\Domain\Integration\Enums\ApiScope;
use App\Http\Api\OpenApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

/** Sistem lain yang memanggil API atas nama satu akun internal. */
final class Integration
{
    public string $token;

    /** @param list<ApiScope>|null $scopes Bawaannya semua cakupan yang tersedia bagi akun ini */
    public function __construct(public User $user, ?array $scopes = null)
    {
        $this->token = app(IssueApiToken::class)->execute($user, self::data($user, $scopes))->plainTextToken;
    }

    /**
     * @param  list<ApiScope>|null  $scopes
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function data(User $user, ?array $scopes = null, array $overrides = []): array
    {
        return [
            'name' => 'Akuntansi', 'scopes' => $scopes === null ? array_keys(ApiScope::optionsFor($user)) : array_column($scopes, 'value'),
            'expires_at' => now('Asia/Jakarta')->addDays(30)->toDateString(), 'current_password' => 'KataSandi12345', ...$overrides,
        ];
    }

    /** @param array<string, mixed> $data */
    public function send(string $method, string $path, array $data = []): TestResponse
    {
        // Guard menyimpan pengguna selama satu proses. Di server, setiap permintaan mulai dari awal.
        Auth::forgetGuards();
        $files = array_filter($data, fn (mixed $value): bool => $value instanceof UploadedFile);
        $headers = ['Authorization' => "Bearer {$this->token}"];

        return $files === [] ? test()->json($method, "/api/v1/{$path}", $data, $headers) : test()->call($method, "/api/v1/{$path}", array_diff_key($data, $files), [], $files, ['HTTP_AUTHORIZATION' => $headers['Authorization']]);
    }

    public function get(string $path): TestResponse
    {
        return $this->send('GET', $path);
    }

    /** Memeriksa jawaban terhadap skema OpenAPI-nya: tidak ada field yang kurang, lebih, atau salah jenis. */
    public static function matches(mixed $value, array $schema, string $path = '$'): void
    {
        $document = app(OpenApi::class)->document();

        if (isset($schema['$ref'])) {
            $schema = $document['components']['schemas'][basename((string) $schema['$ref'])];
        }

        $type = match (true) {
            $value === null => 'null', is_bool($value) => 'boolean', is_int($value) => 'integer', is_string($value) => 'string', $value instanceof \stdClass => 'object', is_array($value) => 'array', default => get_debug_type($value),
        };
        expect(in_array($type, (array) $schema['type'], true))->toBeTrue("{$path} berjenis {$type}");

        if (isset($schema['pattern']) && $value !== null) {
            expect($value)->toMatch("/{$schema['pattern']}/", $path);
        }

        if (isset($schema['enum'])) {
            expect(in_array($value, $schema['enum'], true))->toBeTrue($path);
        }

        if ($type === 'object' && isset($schema['properties'])) {
            expect(array_keys((array) $value))->toEqualCanonicalizing(array_keys($schema['properties']), $path);

            foreach ($schema['properties'] as $name => $property) {
                self::matches($value->{$name}, $property, "{$path}.{$name}");
            }
        }

        foreach ($type === 'array' ? $value : [] as $index => $item) {
            self::matches($item, $schema['items'], "{$path}[{$index}]");
        }
    }
}
