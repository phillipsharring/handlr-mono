<?php

declare(strict_types=1);

use Handlr\Views\Escape;

// --- Escape: one method per output context ------------------------------

it('html: escapes quotes and angle brackets', function () {
    expect(Escape::html('<a href="x">'))
        ->toBe('&lt;a href=&quot;x&quot;&gt;');
});

it('url: raw-url-encodes', function () {
    expect(Escape::url('a b&c'))->toBe('a%20b%26c');
});

it('js: returns a complete, quoted JS string literal', function () {
    expect(Escape::js('hi'))->toBe('"hi"');
});

it('js: a value cannot close the script tag or break out of an attribute', function () {
    $out = Escape::js('</script><img src=x onerror=alert(1)> "q" \'a\' &amp;');

    expect($out)->not->toContain('<')
        ->not->toContain('>')
        ->not->toContain('&')
        ->not->toContain("'");
    // the only double quotes are the literal's own delimiters
    expect(substr_count($out, '"'))->toBe(2);
    expect(json_decode($out))->toBe('</script><img src=x onerror=alert(1)> "q" \'a\' &amp;');
});

it('js: encodes arrays, numbers, booleans and null', function () {
    expect(Escape::js(['a' => 1, 'b' => [true, null]]))->toBe('{"a":1,"b":[true,null]}');
    expect(Escape::js(42))->toBe('42');
});

it('js: replaces invalid UTF-8 instead of failing', function () {
    expect(json_decode(Escape::js("ok\xB1")))->toBe("ok\u{FFFD}");
});

it('pdf: normalizes smart quotes and strips non-ASCII', function () {
    // U+201C/U+201D curly quotes -> straight; emoji stripped
    $in = "\xE2\x80\x9Chi\xE2\x80\x9D\xF0\x9F\x98\x80";
    expect(Escape::pdf($in))->toBe('"hi"');
});

it('pdf: maps recursively over arrays', function () {
    expect(Escape::pdf(["a\xF0\x9F\x98\x80", 'b']))->toBe(['a', 'b']);
});
