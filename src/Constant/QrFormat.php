<?php

declare(strict_types=1);

namespace Clesson\QrCode\Constant;

/**
 * Supported binary output formats.
 *
 * @package Clesson\QrCode
 * @subpackage Constant
 */
final class QrFormat
{
    /** Raster PNG output. */
    public const PNG = 'png';
    /** Vector SVG output. */
    public const SVG = 'svg';

    /** Returns translated output labels. */
    public static function options(): array
    {
        return [
            self::PNG => _t(__CLASS__ . '.PNG', 'PNG'),
            self::SVG => _t(__CLASS__ . '.SVG', 'SVG'),
        ];
    }

    /** Returns a translated output label. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }
}
