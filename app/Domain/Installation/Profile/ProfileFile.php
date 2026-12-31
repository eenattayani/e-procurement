<?php

namespace App\Domain\Installation\Profile;

use App\Domain\Installation\Enums\ProfileSection;
use App\Support\Version;
use Illuminate\Validation\ValidationException;
use JsonException;

/** Berkas profil. Susunannya ditulis di docs/ARCHITECTURE.md. */
final readonly class ProfileFile
{
    public const string FORMAT = 'eprocurement-profile';

    /** Naik hanya bila susunan berkas berubah sehingga versi lama tidak dapat membacanya. */
    public const int SCHEMA_VERSION = 1;

    public const int MAX_KILOBYTES = 2048;

    /** @param array<string, array<mixed>> $sections */
    private function __construct(public string $appVersion, private array $sections) {}

    /** @param array<string, array<mixed>> $sections */
    public static function encode(array $sections): string
    {
        return json_encode([
            'format' => self::FORMAT, 'schema_version' => self::SCHEMA_VERSION, 'app_version' => Version::CURRENT, 'exported_at' => now()->toIso8601String(),
            'sections' => $sections,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function decode(string $json): self
    {
        if (strlen($json) > self::MAX_KILOBYTES * 1024) {
            self::fail(__('Berkas profil terlalu besar.'));
        }

        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::fail(__('Berkas bukan JSON yang sah.'));
        }

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_int($data['schema_version'] ?? null) || ! is_array($data['sections'] ?? null)) {
            self::fail(__('Berkas bukan profil konfigurasi aplikasi ini.'));
        }

        if ($data['schema_version'] > self::SCHEMA_VERSION) {
            self::fail(__('Profil dibuat oleh versi aplikasi yang lebih baru (:version). Perbarui aplikasi ini lebih dulu.', ['version' => is_string($data['app_version'] ?? null) ? $data['app_version'] : '?']));
        }

        $sections = [];

        foreach (ProfileSection::cases() as $section) {
            if (! array_key_exists($section->value, $data['sections'])) {
                continue;
            }

            $content = $data['sections'][$section->value];

            if (! is_array($content) || (! $section->isMap() && (! array_is_list($content) || array_filter($content, is_array(...)) !== $content))) {
                self::fail(__('Isi bagian ":section" tidak sesuai susunan profil.', ['section' => $section->label()]));
            }

            $sections[$section->value] = $content;
        }

        return new self(is_string($data['app_version'] ?? null) ? mb_substr($data['app_version'], 0, 30) : '?', $sections);
    }

    /** @return array<mixed>|null */
    public function section(ProfileSection $section): ?array
    {
        return $this->sections[$section->value] ?? null;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
