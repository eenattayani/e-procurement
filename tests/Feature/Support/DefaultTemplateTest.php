<?php

use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplateRenderer;

it('mengisi semua placeholder pada template bawaan', function (TemplateCode $code) {
    $renderer = app(TemplateRenderer::class);
    $data = array_map(fn (string $label): string => "isi {$label}", $code->placeholders());
    $text = implode("\n", $renderer->render($code, $data));

    // Kurung tunggal pernah lolos tanpa galat dan tampil mentah di email vendor.
    expect($renderer->unknownPlaceholders($code, $code->defaultSubject().$code->defaultBody()))->toBe([])
        ->and($text)->not->toContain('{')->not->toContain('}');
})->with(TemplateCode::cases());
