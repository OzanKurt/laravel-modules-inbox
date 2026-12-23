<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Allowlist HTML sanitiser for message bodies, built on ext-dom so the module
 * needs no extra dependency. Unknown elements are unwrapped (their text is
 * kept), dangerous ones are dropped with their content, every attribute except
 * a short allowlist is removed, and links only keep http, https and mailto
 * targets. Images are dropped so a message can never load a remote resource.
 */
final class HtmlSanitizer
{
    /** @var list<string> */
    private const array ALLOWED = [
        'a', 'b', 'blockquote', 'br', 'code', 'del', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'li', 'ol', 'p', 'pre', 's', 'small', 'span', 'strong', 'sub', 'sup',
        'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    /** @var list<string> */
    private const array DROP_WITH_CONTENT = [
        'applet', 'audio', 'base', 'button', 'canvas', 'embed', 'form', 'frame', 'frameset', 'head',
        'iframe', 'img', 'input', 'link', 'math', 'meta', 'noembed', 'noframes', 'noscript', 'object',
        'picture', 'script', 'select', 'source', 'style', 'svg', 'template', 'textarea', 'title', 'video',
    ];

    /** @var array<string, list<string>> */
    private const array ATTRIBUTES = [
        'a' => ['href', 'title'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    /** @var list<string> */
    private const array SCHEMES = ['http', 'https', 'mailto'];

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><!DOCTYPE html><html><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if ($body === null) {
            return '';
        }

        $this->clean($body);

        $output = '';
        foreach ($body->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private function clean(DOMNode $node): void
    {
        $child = $node->firstChild;

        while ($child !== null) {
            $next = $child->nextSibling;

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $node->removeChild($child);
                } elseif (! in_array($tag, self::ALLOWED, true)) {
                    $this->clean($child);
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                } else {
                    $this->cleanAttributes($child, $tag);
                    $this->clean($child);
                }
            } elseif (! $child instanceof DOMText) {
                // Comments, processing instructions and the like.
                $node->removeChild($child);
            }

            $child = $next;
        }
    }

    private function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ATTRIBUTES[$tag] ?? [];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);

            if (! in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->nodeName);
            }
        }

        if ($tag !== 'a') {
            return;
        }

        $href = $element->getAttribute('href');

        if ($href !== '' && ! $this->isSafeUrl($href)) {
            $element->removeAttribute('href');
        }

        if ($element->hasAttribute('href')) {
            $element->setAttribute('rel', 'noopener noreferrer nofollow');
            $element->setAttribute('target', '_blank');
        }
    }

    private function isSafeUrl(string $url): bool
    {
        // Browsers ignore control characters and whitespace inside a scheme
        // ("java\tscript:"), so compare without them.
        $normalised = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $url));

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/', $normalised, $match) !== 1) {
            // No scheme: a relative URL or a fragment.
            return ! str_contains($normalised, ':') || preg_match('/^[^:]*[\/?#]/', $normalised) === 1;
        }

        return in_array($match[1], self::SCHEMES, true);
    }
}
