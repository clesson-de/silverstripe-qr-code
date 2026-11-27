<?php

declare(strict_types=1);

namespace Clesson\QrCode\Constant;

use Endroid\QrCode\ErrorCorrectionLevel;

/**
 * Supported correction levels and their endroid equivalents.
 *
 * @package Clesson\QrCode
 * @subpackage Constant
 */
final class QrCorrection
{
    /** Low error correction. */
    public const LOW = 'L';
    /** Medium error correction. */
    public const MEDIUM = 'M';
    /** Quartile error correction. */
    public const QUARTILE = 'Q';
    /** High error correction, mandatory for logos. */
    public const HIGH = 'H';

    /** Returns translated correction labels. */
    public static function options(): array
    {
        return [
            self::LOW => _t(__CLASS__ . '.LOW', 'L - Low'),
            self::MEDIUM => _t(__CLASS__ . '.MEDIUM', 'M - Medium'),
            self::QUARTILE => _t(__CLASS__ . '.QUARTILE', 'Q - Quartile'),
            self::HIGH => _t(__CLASS__ . '.HIGH', 'H - High'),
        ];
    }

    /** Returns a translated correction label. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }

    /** Maps a validated correction identifier to endroid's enum. */
    public static function endroid(string $value): ErrorCorrectionLevel
    {
        return match ($value) {
            self::LOW => ErrorCorrectionLevel::Low,
            self::MEDIUM => ErrorCorrectionLevel::Medium,
            self::QUARTILE => ErrorCorrectionLevel::Quartile,
            self::HIGH => ErrorCorrectionLevel::High,
        };
    }
}
