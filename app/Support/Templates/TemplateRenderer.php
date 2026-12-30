<?php

namespace App\Support\Templates;

use App\Support\Settings\Settings;

/** Hanya mengganti placeholder terdaftar. Isi template tidak pernah dijalankan sebagai kode. */
class TemplateRenderer
{
    private const string PATTERN = '/\{\{\s*([a-z_]+)\s*\}\}/';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array<string, string>  $data
     * @return array{subject: string, body: string} Teks polos. Escape HTML dilakukan di view.
     */
    public function render(TemplateCode $code, array $data): array
    {
        $template = DocumentTemplate::query()
            ->where(['code' => $code, 'channel' => $code->channel(), 'is_active' => true])
            ->latest('version')
            ->first();

        $data += [
            'nama_produk' => $this->settings->string('identity.product_name'),
            'nama_perusahaan' => $this->settings->string('identity.company_name'),
        ];
        $data = array_intersect_key($data, $code->placeholders());

        return [
            'subject' => str_replace(["\r", "\n"], ' ', $this->replace($template->subject ?? $code->defaultSubject(), $data)),
            'body' => $this->replace($template->body ?? $code->defaultBody(), $data),
        ];
    }

    /** @return list<string> */
    public function unknownPlaceholders(TemplateCode $code, string $text): array
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $text, $matches);

        return array_values(array_diff(array_map(trim(...), $matches[1]), array_keys($code->placeholders())));
    }

    /** @param array<string, string> $data */
    private function replace(string $text, array $data): string
    {
        return (string) preg_replace_callback(self::PATTERN, fn (array $match): string => $data[$match[1]] ?? '', $text);
    }
}
