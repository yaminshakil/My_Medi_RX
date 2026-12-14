<?php

namespace App\Services\Settings;

class ThemeColorService
{
    /**
     * WCAG AA minimum contrast for normal-size text.
     */
    public const MINIMUM_TEXT_CONTRAST = 4.5;

    /**
     * Return the admin-chosen background color, darkened only as much as needed
     * for white text on it to meet the WCAG AA contrast minimum.
     */
    public function readableWithWhiteText(?string $hexColor, string $fallback): string
    {
        $rgb = $this->parseHex($hexColor) ?? $this->parseHex($fallback);

        if ($rgb === null) {
            return $fallback;
        }

        $factor = 1.0;
        $darkened = $rgb;

        while ($this->contrastWithWhite($darkened) < self::MINIMUM_TEXT_CONTRAST && $factor > 0.05) {
            $factor -= 0.02;
            $darkened = array_map(fn (int $channel): int => (int) round($channel * $factor), $rgb);
        }

        return sprintf('#%02x%02x%02x', ...$darkened);
    }

    /**
     * Contrast ratio between white and the given color.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public function contrastWithWhite(array $rgb): float
    {
        return 1.05 / ($this->relativeLuminance($rgb) + 0.05);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function relativeLuminance(array $rgb): float
    {
        [$red, $green, $blue] = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function parseHex(?string $hexColor): ?array
    {
        if ($hexColor === null || ! preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($hexColor), $matches)) {
            return null;
        }

        $hex = $matches[1];

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
