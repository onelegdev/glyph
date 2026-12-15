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
    ['<svg><?php system("id"); ?></svg>', 'a PHP tag'],
    ['<svg><text>{{ $user }}</text></svg>', 'Blade output'],
    ['<svg><text>{!! $user !!}</text></svg>', 'Blade output'],
    ['<svg><text>@php system("id") @endphp</text></svg>', 'a Blade directive'],
    ['<svg data-x="@include(\'secrets\')"></svg>', 'a Blade directive'],
    ['<svg><x-alert/></svg>', 'a component tag'],
    ['<svg><flux:button/></svg>', 'a component tag'],
    ['<svg><script>alert(1)</script></svg>', 'a script'],
    ['<svg><foreignObject><div/></foreignObject></svg>', 'foreign content'],
    ['<svg onload="alert(1)"></svg>', 'an event handler'],
    ['<svg><path onclick="alert(1)" d="M0 0"/></svg>', 'an event handler'],
    ['<svg><a href="javascript:alert(1)"><path d="M0 0"/></a></svg>', 'a javascript: link'],
]);

it('reads a comment as nothing, whatever is in it', function () {
    $drawing = Drawing::parse('<svg fill="none"><!-- {{ $user }} --><path d="M0 0"/></svg>', 'bell.svg');

    expect($drawing->lines)->toBe(['    <path d="M0 0"/>']);
});
