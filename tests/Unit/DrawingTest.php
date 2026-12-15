<?php

declare(strict_types=1);

use Onelegdev\Icons\Targets\Drawing;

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
