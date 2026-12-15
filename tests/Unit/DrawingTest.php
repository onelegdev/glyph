<?php

declare(strict_types=1);

use Onelegdev\Glyph\Targets\Drawing;

it('keeps what describes the drawing and drops what describes its use', function () {
    $drawing = Drawing::parse(
        '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon icon-tabler" aria-hidden="true" data-slot="icon" focusable="false" role="img"><path d="M0 0"/></svg>',
        'bell.svg',
    );

    expect($drawing->attributes)->toBe([
        'xmlns' => 'http://www.w3.org/2000/svg',
        'viewBox' => '0 0 24 24',
        'fill' => 'none',
        'stroke' => 'currentColor',
        'stroke-width' => '2',
    ]);
});

it('reads attributes in either kind of quote', function () {
    $drawing = Drawing::parse("<svg viewBox='0 0 16 16' fill=\"currentColor\"><path d='M0 0'/></svg>", 'bell.svg');

    expect($drawing->attributes)->toBe(['viewBox' => '0 0 16 16', 'fill' => 'currentColor']);
});

it('fills a drawing that says nothing about paint with the current colour', function () {
    // Material Symbols ships its drawings like this, and a browser fills them
    // black.
    $drawing = Drawing::parse('<svg xmlns="http://www.w3.org/2000/svg" height="48" viewBox="0 -960 960 960" width="48"><path d="M0 0"/></svg>', 'check.svg');

    expect($drawing->attributes)->toBe([
        'xmlns' => 'http://www.w3.org/2000/svg',
        'viewBox' => '0 -960 960 960',
        'fill' => 'currentColor',
    ]);
});

it('puts one tag on each line, whatever the source did', function () {
    $drawing = Drawing::parse(<<<'SVG'
        <?xml version="1.0" encoding="UTF-8"?>
        <!-- Exported by hand -->
        <svg viewBox="0 0 24 24" fill="currentColor"><path
            d="M5 18H19V11"
            fill-rule="evenodd"></path><circle cx="12" cy="12" r="2" /></svg>
        SVG, 'bell.svg');

    expect($drawing->lines)->toBe([
        '    <path d="M5 18H19V11" fill-rule="evenodd"/>',
        '    <circle cx="12" cy="12" r="2"/>',
    ]);
});

it('keeps a group closed and indents what is inside it', function () {
    $drawing = Drawing::parse('<svg viewBox="0 0 16 16"><g clip-path="url(#a)"><path d="M0 0"/></g><defs><clipPath id="a"><path d="M0 0h16v16H0z"/></clipPath></defs></svg>', 'bell.svg');

    expect($drawing->lines)->toBe([
        '    <g clip-path="url(#a)">',
        '        <path d="M0 0"/>',
        '    </g>',
        '    <defs>',
        '        <clipPath id="a">',
        '            <path d="M0 0h16v16H0z"/>',
        '        </clipPath>',
        '    </defs>',
    ]);
});

it('reads the stroke width a drawing states', function () {
    expect(Drawing::parse('<svg stroke="currentColor" stroke-width="1.5"></svg>', 'a.svg')->strokeWidth())->toBe(1.5)
        ->and(Drawing::parse('<svg fill="currentColor"></svg>', 'a.svg')->strokeWidth())->toBeNull();
});

it('refuses a file that is not an SVG', function () {
    Drawing::parse('<html></html>', 'bell.svg');
})->throws(InvalidArgumentException::class, '[bell.svg] is not an SVG.');

it('refuses a drawing that would run once it is in a Blade file', function (string $svg, string $what) {
    expect(fn () => Drawing::parse($svg, 'bell.svg'))
        ->toThrow(InvalidArgumentException::class, "[bell.svg] holds {$what}");
})->with([
    'php tag' => ['<svg><?php system("id"); ?></svg>', 'a PHP tag'],
    'blade echo' => ['<svg><title>{{ $user }}</title></svg>', 'Blade output'],
    'raw blade echo' => ['<svg><title>{!! $user !!}</title></svg>', 'Blade output'],
    'encoded blade echo' => ['<svg><title>&#123;&#123; $user }}</title></svg>', 'Blade output'],
    'blade directive' => ['<svg><title>@php system("id") @endphp</title></svg>', 'a Blade directive'],
    'directive in a value' => ['<svg><path id="@include(\'secrets\')" d="M0 0"/></svg>', 'a Blade directive'],
    'component tag' => ['<svg><x-alert/></svg>', 'a <x-alert> element'],
    'flux tag' => ['<svg xmlns:flux="urn:flux"><flux:button/></svg>', 'a <flux:button> element'],
    'script' => ['<svg><script>alert(1)</script></svg>', 'a <script> element'],
    'foreign object' => ['<svg><foreignObject><div/></foreignObject></svg>', 'a <foreignObject> element'],
    'style sheet' => ['<svg><style>body{display:none}</style></svg>', 'a <style> element'],
    'image' => ['<svg><image href="https://evil.test/x.png"/></svg>', 'a <image> element'],
    'handler on the root' => ['<svg onload="alert(1)"></svg>', 'the [onload] attribute'],
    'handler on a path' => ['<svg><path onclick="alert(1)" d="M0 0"/></svg>', 'the [onclick] attribute'],
    'alpine init' => ['<svg><path x-init="alert(document.cookie)" d="M0 0"/></svg>', 'the [x-init] attribute'],
    'alpine listener' => ['<svg><path x-on:click="fetch(\'//evil\')" d="M0 0"/></svg>', 'the [x-on:click] attribute'],
    'alpine on the root' => ['<svg viewBox="0 0 24 24" x-init="alert(1)"><path d="M0 0"/></svg>', 'the [x-init] attribute'],
    'livewire action' => ['<svg><path wire:click="delete" d="M0 0"/></svg>', 'the [wire:click] attribute'],
    'style attribute' => ['<svg><path style="fill:red" d="M0 0"/></svg>', 'the [style] attribute'],
    'link' => ['<svg><a href="javascript:alert(1)"><path d="M0 0"/></a></svg>', 'a <a> element'],
    'encoded link' => ['<svg><use href="javascript&#58;alert(1)"/></svg>', 'a link to [javascript:alert(1)]'],
    'link out of the drawing' => ['<svg><use xmlns:xlink="http://www.w3.org/1999/xlink" xlink:href="https://evil.test/a.svg#a"/></svg>', 'a link to [https://evil.test/a.svg#a]'],
    'paint from elsewhere' => ['<svg><path fill="url(https://evil.test/a.svg#a)" d="M0 0"/></svg>', 'a reference to [url(https://evil.test/a.svg#a)]'],
    'text in the drawing' => ['<svg><g>hello</g></svg>', 'text outside a title'],
    'markup in a title' => ['<svg><title><path d="M0 0"/></title></svg>', 'markup inside a <title>'],
    'upper-case script' => ['<svg><SCRIPT>alert(1)</SCRIPT></svg>', 'a <SCRIPT> element'],
    'prefixed script' => ['<svg xmlns="http://www.w3.org/2000/svg" xmlns:s="http://www.w3.org/2000/svg"><s:script>alert(1)</s:script></svg>', 'a <s:script> element'],
    'allowed name in another namespace' => ['<svg><h:path xmlns:h="http://www.w3.org/1999/xhtml" d="M0 0"/></svg>', 'a <h:path> element'],
    'animation' => ['<svg><animate attributeName="href" to="javascript:alert(1)"/></svg>', 'a <animate> element'],
    'set' => ['<svg><set attributeName="onmouseover" to="alert(1)"/></svg>', 'a <set> element'],
    'upper-case handler' => ['<svg><path ONCLICK="alert(1)" d="M0 0"/></svg>', 'the [ONCLICK] attribute'],
    'alpine shorthand' => ['<svg xmlns:x="urn:x"><path x:data="{}" d="M0 0"/></svg>', 'the [x:data] attribute'],
    'xml base' => ['<svg><path xml:base="javascript:alert(1)" d="M0 0"/></svg>', 'the [xml:base] attribute'],
    'link with a leading space' => ['<svg><use href=" javascript:alert(1)"/></svg>', 'a link to [ javascript:alert(1)]'],
    'link to a fragment elsewhere' => ['<svg><use href="a.svg#p"/></svg>', 'a link to [a.svg#p]'],
    'paint with a space' => ['<svg><path fill="url( https://evil.test/a.svg#a)" d="M0 0"/></svg>', 'a reference to [url( https://evil.test/a.svg#a)]'],
    'paint in upper case' => ['<svg><path fill="URL(https://evil.test/a.svg#a)" d="M0 0"/></svg>', 'a reference to [URL(https://evil.test/a.svg#a)]'],
    'paint behind a css escape' => ['<svg><path fill="u\72l(https://evil.test/a.svg#a)" d="M0 0"/></svg>', 'a backslash in the [fill] attribute'],
    'mask behind a css escape' => ['<svg><g mask="\75rl(/logout)"><path d="M0 0"/></g></svg>', 'a backslash in the [mask] attribute'],
    'blade in a value' => ['<svg><path d="{{ $user }}"/></svg>', 'Blade output'],
    'blade in a cdata title' => ['<svg><title><![CDATA[{{ $user }}]]></title></svg>', 'Blade output'],
    'encoded directive' => ['<svg><title>&#64;php system("id") &#64;endphp</title></svg>', 'a Blade directive'],
    'directive on the root' => ['<svg viewBox="@include(\'secrets\')"></svg>', 'a Blade directive'],
    'php tag in cdata' => ['<svg><g><![CDATA[<?php system("id"); ?>]]></g></svg>', 'text outside a title'],
]);

it('accepts what draws something', function (string $inside, array $lines) {
    $drawing = Drawing::parse(
        '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24">'.$inside.'</svg>',
        'bell.svg',
    );

    expect($drawing->lines)->toBe($lines);
})->with([
    'path' => ['<path d="M0 0h24v24H0z" fill-rule="evenodd" clip-rule="evenodd" pathLength="1"/>', ['    <path d="M0 0h24v24H0z" fill-rule="evenodd" clip-rule="evenodd" pathLength="1"/>']],
    'circle' => ['<circle cx="12" cy="12" r="10"/>', ['    <circle cx="12" cy="12" r="10"/>']],
    'ellipse' => ['<ellipse cx="12" cy="12" rx="10" ry="5"/>', ['    <ellipse cx="12" cy="12" rx="10" ry="5"/>']],
    'line' => ['<line x1="0" y1="0" x2="24" y2="24"/>', ['    <line x1="0" y1="0" x2="24" y2="24"/>']],
    'polyline' => ['<polyline points="0 0 12 12 24 0"/>', ['    <polyline points="0 0 12 12 24 0"/>']],
    'polygon' => ['<polygon points="0 0 12 12 24 0"/>', ['    <polygon points="0 0 12 12 24 0"/>']],
    'rect' => ['<rect x="2" y="2" width="20" height="20" rx="2" ry="2"/>', ['    <rect x="2" y="2" width="20" height="20" rx="2" ry="2"/>']],
    'stroke' => [
        '<path d="M0 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="2 2" stroke-dashoffset="1" stroke-opacity=".5" vector-effect="non-scaling-stroke"/>',
        ['    <path d="M0 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="2 2" stroke-dashoffset="1" stroke-opacity=".5" vector-effect="non-scaling-stroke"/>'],
    ],
    'paint' => [
        '<path d="M0 0" fill="currentColor" fill-opacity=".4" opacity=".8" color="red" display="inline" visibility="visible" shape-rendering="geometricPrecision" paint-order="stroke"/>',
        ['    <path d="M0 0" fill="currentColor" fill-opacity=".4" opacity=".8" color="red" display="inline" visibility="visible" shape-rendering="geometricPrecision" paint-order="stroke"/>'],
    ],
    'group' => ['<g id="a" class="b" transform="translate(1 1)"><path d="M0 0"/></g>', ['    <g id="a" class="b" transform="translate(1 1)">', '        <path d="M0 0"/>', '    </g>']],
    'clip path' => [
        '<defs><clipPath id="c" clipPathUnits="userSpaceOnUse"><rect width="24" height="24"/></clipPath></defs><g clip-path="url(#c)"/>',
        ['    <defs>', '        <clipPath id="c" clipPathUnits="userSpaceOnUse">', '            <rect width="24" height="24"/>', '        </clipPath>', '    </defs>', '    <g clip-path="url(#c)"/>'],
    ],
    'mask' => [
        '<mask id="m" maskUnits="userSpaceOnUse" maskContentUnits="userSpaceOnUse" x="0" y="0" width="24" height="24"><rect width="24" height="24" fill="white"/></mask><path d="M0 0" mask="url(#m)"/>',
        ['    <mask id="m" maskUnits="userSpaceOnUse" maskContentUnits="userSpaceOnUse" x="0" y="0" width="24" height="24">', '        <rect width="24" height="24" fill="white"/>', '    </mask>', '    <path d="M0 0" mask="url(#m)"/>'],
    ],
    'linear gradient' => [
        '<linearGradient id="l" gradientTransform="rotate(90)" spreadMethod="pad"><stop offset="0" stop-color="#fff" stop-opacity="1"/></linearGradient>',
        ['    <linearGradient id="l" gradientTransform="rotate(90)" spreadMethod="pad">', '        <stop offset="0" stop-color="#fff" stop-opacity="1"/>', '    </linearGradient>'],
    ],
    'radial gradient' => [
        '<radialGradient id="r" cx="12" cy="12" r="12" fx="10" fy="10" fr="1"><stop offset="1"/></radialGradient><circle cx="12" cy="12" r="12" fill="url(#r)"/>',
        ['    <radialGradient id="r" cx="12" cy="12" r="12" fx="10" fy="10" fr="1">', '        <stop offset="1"/>', '    </radialGradient>', '    <circle cx="12" cy="12" r="12" fill="url(#r)"/>'],
    ],
    'use by href' => ['<use href="#a" x="1" y="1"/>', ['    <use href="#a" x="1" y="1"/>']],
    'use by xlink' => ['<use xlink:href="#a"/>', ['    <use href="#a"/>']],
    'title and description' => ['<title>Bell</title><desc>A ringing bell</desc>', ['    <title>Bell</title>', '    <desc>A ringing bell</desc>']],
    'title in cdata' => ['<title><![CDATA[Bell & whistle]]></title>', ['    <title>Bell &amp; whistle</title>']],
    'preserved space' => ['<title xml:space="preserve">Bell</title>', ['    <title xml:space="preserve">Bell</title>']],
    'an at sign that is not a directive' => ['<title>Mail @ 2x</title>', ['    <title>Mail @ 2x</title>']],
]);

it('refuses a drawing that is not well-formed XML', function (string $svg) {
    expect(fn () => Drawing::parse($svg, 'bell.svg'))
        ->toThrow(InvalidArgumentException::class, '[bell.svg] is not an SVG that can be read as XML.');
})->with([
    'html image' => ['<svg><img/src/onerror=alert(1)></svg>'],
    'handler after a slash' => ['<svg><path/onclick="alert(1)"></svg>'],
    'handler without a space' => ['<svg><path d="M0 0"onclick="alert(1)"/></svg>'],
    'entity from a doctype' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "{{ 1 }}">]><svg><title>&x;</title></svg>'],
]);

it('writes what it allows from the parsed drawing, not from the source', function () {
    $drawing = Drawing::parse(<<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24" fill="none">
            <title>Bell &amp; &lt;whistle&gt;</title>
            <defs>
                <linearGradient id="g" x1="0" y1="0" x2="1" y2="1" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="red"/></linearGradient>
                <mask id="m"><rect width="24" height="24" fill="white"/></mask>
                <path id="p" d="M0 0"/>
            </defs>
            <g mask="url(#m)" transform="rotate(45 12 12)">
                <circle cx="12" cy="12" r="2" fill="url(#g)"/>
                <ellipse cx="1" cy="1" rx="1" ry="2"/>
                <line x1="0" y1="0" x2="1" y2="1" stroke-linecap="round"/>
                <polyline points="0 0 1 1"/><polygon points="0 0 1 1 1 0"/>
                <use xlink:href="#p"/><use href="#p"/>
            </g>
        </svg>
        SVG, 'bell.svg');

    expect($drawing->attributes)->toBe([
        'xmlns' => 'http://www.w3.org/2000/svg',
        'xmlns:xlink' => 'http://www.w3.org/1999/xlink',
        'viewBox' => '0 0 24 24',
        'fill' => 'none',
    ])->and($drawing->lines)->toBe([
        '    <title>Bell &amp; &lt;whistle&gt;</title>',
        '    <defs>',
        '        <linearGradient id="g" x1="0" y1="0" x2="1" y2="1" gradientUnits="userSpaceOnUse">',
        '            <stop offset="0" stop-color="red"/>',
        '        </linearGradient>',
        '        <mask id="m">',
        '            <rect width="24" height="24" fill="white"/>',
        '        </mask>',
        '        <path id="p" d="M0 0"/>',
        '    </defs>',
        '    <g mask="url(#m)" transform="rotate(45 12 12)">',
        '        <circle cx="12" cy="12" r="2" fill="url(#g)"/>',
        '        <ellipse cx="1" cy="1" rx="1" ry="2"/>',
        '        <line x1="0" y1="0" x2="1" y2="1" stroke-linecap="round"/>',
        '        <polyline points="0 0 1 1"/>',
        '        <polygon points="0 0 1 1 1 0"/>',
        '        <use href="#p"/>',
        '        <use href="#p"/>',
        '    </g>',
    ]);
});

it('reads a comment as nothing, whatever is in it', function () {
    $drawing = Drawing::parse('<svg fill="none"><!-- {{ $user }} --><path d="M0 0"/></svg>', 'bell.svg');

    expect($drawing->lines)->toBe(['    <path d="M0 0"/>']);
});
