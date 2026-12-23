<?php

declare(strict_types=1);

use Kurt\Modules\Inbox\Support\HtmlSanitizer;

beforeEach(fn () => $this->clean = fn (string $html): string => (new HtmlSanitizer)->sanitize($html));

dataset('xss', [
    'script tag' => ['<p>hi</p><script>alert(1)</script>'],
    'script after closing body' => ['</body></html><script>alert(1)</script>'],
    'img onerror' => ['<img src=x onerror=alert(1)>'],
    'svg onload' => ['<svg onload=alert(1)><circle/></svg>'],
    'event handler on allowed tag' => ['<p onclick="alert(1)" onmouseover=alert(1)>x</p>'],
    'javascript link' => ['<a href="javascript:alert(1)">x</a>'],
    'javascript link with tab' => ["<a href=\"java\tscript:alert(1)\">x</a>"],
    'javascript link with entities' => ['<a href="&#106;avascript:alert(1)">x</a>'],
    'javascript link uppercase and space' => ['<a href="  JaVaScRiPt:alert(1)">x</a>'],
    'data uri link' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
    'vbscript link' => ['<a href="vbscript:msgbox(1)">x</a>'],
    'iframe' => ['<iframe src="https://evil.test"></iframe>'],
    'style attribute' => ['<p style="background:url(javascript:alert(1))">x</p>'],
    'style tag' => ['<style>body{background:url("javascript:alert(1)")}</style>'],
    'form action' => ['<form action="javascript:alert(1)"><button>x</button></form>'],
    'object' => ['<object data="javascript:alert(1)"></object>'],
    'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">'],
    'unknown element with handler' => ['<details open ontoggle=alert(1)>x</details>'],
    'comment trick' => ['<!--<script>alert(1)</script>-->'],
    'nested broken markup' => ['<scr<script>ipt>alert(1)</script>'],
    'math mxss' => ['<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>'],
]);

it('neutralises XSS payloads', function (string $payload) {
    $out = ($this->clean)($payload);

    expect(strtolower($out))
        ->not->toContain('<script')
        ->not->toContain('<img')
        ->not->toContain('<svg')
        ->not->toContain('<iframe')
        ->not->toContain('<style')
        ->not->toContain('<form')
        ->not->toContain('<object')
        ->not->toContain('<meta')
        ->not->toContain('onerror')
        ->not->toContain('onload')
        ->not->toContain('onclick')
        ->not->toContain('ontoggle')
        ->not->toContain('javascript:')
        ->not->toContain('vbscript:')
        ->not->toContain('data:text')
        ->not->toContain('style=');
})->with('xss');

it('keeps allowed formatting and safe links', function () {
    $out = ($this->clean)('<p>Hello <strong>bold</strong> <em>it</em> <a href="https://example.test/a?b=1" title="t">link</a> <a href="mailto:a@b.test">mail</a> <a href="/relative">rel</a></p><ul><li>one</li></ul>');

    expect($out)
        ->toContain('<strong>bold</strong>')
        ->toContain('<em>it</em>')
        ->toContain('href="https://example.test/a?b=1"')
        ->toContain('rel="noopener noreferrer nofollow"')
        ->toContain('href="mailto:a@b.test"')
        ->toContain('href="/relative"')
        ->toContain('<li>one</li>');
});

it('unwraps unknown elements but keeps their text', function () {
    expect(($this->clean)('<custom-tag class="x">kept <b>text</b></custom-tag>'))->toBe('kept <b>text</b>');
});

it('keeps unicode text and escapes it safely', function () {
    expect(($this->clean)('<p>Merhaba dünya &lt;tag&gt; çğış</p>'))->toBe('<p>Merhaba dünya &lt;tag&gt; çğış</p>');
});

it('returns an empty string for empty input', function () {
    expect(($this->clean)('   '))->toBe('');
});
