<?php

namespace App\Modules\CommercialProposals\Domain\ValueObjects;

/**
 * Настройки оформления публичного документа (этап 6): whitelist-формат,
 * единственная точка валидации/каноникализации. Применяется к рендеру
 * только из валидированных значений — защита от CSS-инъекций через
 * подставные строки (hex-цвета regex, шрифт/режим/выравнивание — enum).
 * null-поля означают «тема по умолчанию».
 */
final class DesignSettings
{
    public const COLOR_KEYS = ['header_bg', 'footer_bg', 'body_bg', 'text', 'heading'];

    public const FONTS = ['system', 'onest', 'serif'];

    public const BACKGROUND_MODES = ['cover', 'repeat', 'center'];

    public const LOGO_ALIGNS = ['left', 'center', 'right'];

    /** Префикс путей фоновых изображений на приватном диске. */
    public const BACKGROUND_PATH_PREFIX = 'proposal-design/';

    private const HEX_PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    /** CSS font-family стеки по enum шрифта (whitelist). */
    private const FONT_STACKS = [
        'system' => "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
        'onest' => "'Onest', system-ui, sans-serif",
        'serif' => "Georgia, 'Times New Roman', serif",
    ];

    /**
     * @param  array<string, string|null>  $colors
     */
    private function __construct(
        public readonly array $colors,
        public readonly string $font,
        public readonly ?string $backgroundPath,
        public readonly string $backgroundMode,
        public readonly string $logoAlign,
    ) {}

    /**
     * Валидирует и каноникализирует сырой массив. Возвращает null, если
     * вход не массив или хотя бы одно значение не проходит whitelist —
     * рендер тогда использует дефолтную тему, подставные строки
     * игнорируются целиком (не применяются частично).
     */
    public static function tryFrom(mixed $raw): ?self
    {
        if (! is_array($raw)) {
            return null;
        }

        $colors = [];
        $rawColors = $raw['colors'] ?? [];
        if (! is_array($rawColors)) {
            return null;
        }
        foreach (self::COLOR_KEYS as $key) {
            $value = $rawColors[$key] ?? null;
            if ($value !== null && (! is_string($value) || preg_match(self::HEX_PATTERN, $value) !== 1)) {
                return null;
            }
            $colors[$key] = $value !== null ? strtoupper($value) : null;
        }

        $font = $raw['font'] ?? 'system';
        if (! is_string($font) || ! in_array($font, self::FONTS, true)) {
            return null;
        }

        $rawBackground = $raw['background_image'] ?? [];
        if (! is_array($rawBackground)) {
            return null;
        }
        $backgroundPath = $rawBackground['path'] ?? null;
        if ($backgroundPath !== null && ! self::isValidBackgroundPath($backgroundPath)) {
            return null;
        }
        $backgroundMode = $rawBackground['mode'] ?? 'cover';
        if (! is_string($backgroundMode) || ! in_array($backgroundMode, self::BACKGROUND_MODES, true)) {
            return null;
        }

        $logoAlign = $raw['logo_align'] ?? 'left';
        if (! is_string($logoAlign) || ! in_array($logoAlign, self::LOGO_ALIGNS, true)) {
            return null;
        }

        return new self($colors, $font, $backgroundPath, $backgroundMode, $logoAlign);
    }

    /**
     * Путь фона — либо свежая загрузка в каталоге proposal-design/ (без
     * вложенных подкаталогов), либо снапшот выпущенной версии
     * proposals/{id}/v{n}/background.{ext} (копия при выпуске). Всё остальное
     * отклоняется — защита от path traversal при отдаче файла.
     */
    public static function isValidBackgroundPath(mixed $path): bool
    {
        if (! is_string($path) || str_contains($path, '..')) {
            return false;
        }

        if (str_starts_with($path, self::BACKGROUND_PATH_PREFIX)) {
            return $path !== self::BACKGROUND_PATH_PREFIX
                && basename($path) === substr($path, strlen(self::BACKGROUND_PATH_PREFIX));
        }

        return preg_match('#^proposals/\d+/v\d+/background\.(png|jpe?g|webp)$#', $path) === 1;
    }

    public function fontStack(): string
    {
        return self::FONT_STACKS[$this->font];
    }

    /**
     * CSS-переменные для :root документа; только валидированные значения.
     *
     * @return array<string, string>
     */
    public function toCssVariables(): array
    {
        $vars = ['--doc-font' => $this->fontStack()];

        foreach ($this->colors as $key => $value) {
            if ($value !== null) {
                // Имена переменных — с дефисами (--doc-header-bg), как в фолбэках рендера.
                $vars['--doc-'.str_replace('_', '-', $key)] = $value;
            }
        }

        return $vars;
    }

    /**
     * @return array{colors: array<string, string|null>, font: string, background_image: array{path: string|null, mode: string}, logo_align: string}
     */
    public function toArray(): array
    {
        return [
            'colors' => $this->colors,
            'font' => $this->font,
            'background_image' => [
                'path' => $this->backgroundPath,
                'mode' => $this->backgroundMode,
            ],
            'logo_align' => $this->logoAlign,
        ];
    }
}
