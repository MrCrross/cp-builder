<?php

use App\Modules\CommercialProposals\Domain\ValueObjects\DesignSettings;

it('parses a valid design payload and canonicalizes hex colors', function () {
    $design = DesignSettings::tryFrom([
        'colors' => ['header_bg' => '#9c3d2e', 'body_bg' => null],
        'font' => 'serif',
        'background_image' => ['path' => 'proposal-design/bg.png', 'mode' => 'repeat'],
        'logo_align' => 'right',
    ]);

    expect($design)->not->toBeNull()
        ->and($design->colors['header_bg'])->toBe('#9C3D2E')
        ->and($design->colors['body_bg'])->toBeNull()
        ->and($design->colors['footer_bg'])->toBeNull()
        ->and($design->colors['text'])->toBeNull()
        ->and($design->colors['heading'])->toBeNull()
        ->and($design->font)->toBe('serif')
        ->and($design->backgroundPath)->toBe('proposal-design/bg.png')
        ->and($design->backgroundMode)->toBe('repeat')
        ->and($design->logoAlign)->toBe('right');
});

it('fills defaults for missing keys', function () {
    $design = DesignSettings::tryFrom([]);

    expect($design)->not->toBeNull()
        ->and($design->font)->toBe('system')
        ->and($design->backgroundPath)->toBeNull()
        ->and($design->backgroundMode)->toBe('cover')
        ->and($design->logoAlign)->toBe('left');
});

it('returns null instead of applying anything partially', function (mixed $raw) {
    expect(DesignSettings::tryFrom($raw))->toBeNull();
})->with([
    'not an array' => 'red',
    'bad hex' => [['colors' => ['header_bg' => '#12345']]],
    'css injection string' => [['colors' => ['text' => '#fff; } body { display: none; }']]],
    'unknown font' => [['font' => 'comic-sans']],
    'unknown background mode' => [['background_image' => ['mode' => 'stretch']]],
    'unknown logo align' => [['logo_align' => 'diagonal']],
    'colors not an array' => [['colors' => 'red']],
    'background not an array' => [['background_image' => 'proposal-design/bg.png']],
]);

it('validates background paths against traversal and prefix', function (string $path, bool $expected) {
    expect(DesignSettings::isValidBackgroundPath($path))->toBe($expected);
})->with([
    'valid' => ['proposal-design/abc.png', true],
    'snapshot path at issue' => ['proposals/12/v3/background.png', true],
    'snapshot jpeg' => ['proposals/12/v3/background.jpeg', true],
    'snapshot nested traversal name' => ['proposals/12/v3/background.png/../x.png', false],
    'snapshot unknown extension' => ['proposals/12/v3/background.svg', false],
    'snapshot other filename' => ['proposals/12/v3/logo.png', false],
    'prefix only' => ['proposal-design/', false],
    'wrong prefix' => ['branding/logo.png', false],
    'nested directory' => ['proposal-design/sub/bg.png', false],
    'parent traversal' => ['proposal-design/../secret.png', false],
    'absolute path' => ['/etc/passwd', false],
]);

it('emits only set colors as css variables and always emits the font', function () {
    $design = DesignSettings::tryFrom([
        'colors' => ['header_bg' => '#112233'],
        'font' => 'onest',
    ]);

    expect($design->toCssVariables())->toBe([
        '--doc-font' => "'Onest', system-ui, sans-serif",
        '--doc-header-bg' => '#112233',
    ]);
});

it('round-trips through toArray for persistence', function () {
    $raw = [
        'colors' => ['heading' => '#abcdef'],
        'font' => 'system',
        'background_image' => ['path' => null, 'mode' => 'center'],
        'logo_align' => 'center',
    ];

    $design = DesignSettings::tryFrom($raw);

    expect($design->toArray())->toBe([
        'colors' => [
            'header_bg' => null,
            'footer_bg' => null,
            'body_bg' => null,
            'text' => null,
            'heading' => '#ABCDEF',
        ],
        'font' => 'system',
        'background_image' => ['path' => null, 'mode' => 'center'],
        'logo_align' => 'center',
    ]);
});
