<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use Illuminate\Support\Str;
use Kurt\Modules\Inbox\Enums\BodyFormat;

/**
 * Turns a body as written (HTML or markdown) into stored, sanitised HTML and a
 * plain-text preview.
 */
final class BodyRenderer
{
    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    /**
     * @return array{html: string, source: string|null, preview: string}
     */
    public function render(string $body, BodyFormat $format): array
    {
        $html = match ($format) {
            BodyFormat::Html => $this->sanitizer->sanitize($body),
            // Raw HTML inside markdown is escaped and unsafe links are dropped
            // by CommonMark; the result is sanitised again anyway.
            BodyFormat::Markdown => $this->sanitizer->sanitize((string) Str::markdown($body, [
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
            ])),
        };

        return [
            'html' => $html,
            'source' => $format === BodyFormat::Markdown ? $body : null,
            'preview' => $this->preview($html),
        ];
    }

    public function preview(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])[^>]*>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return Str::limit($text, (int) config('inbox.body.preview_length', 140), '...');
    }
}
