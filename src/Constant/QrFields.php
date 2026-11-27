<?php

declare(strict_types=1);

namespace Clesson\QrCode\Constant;

/**
 * Input identifiers and fixed resource limits shared by validation and bootstrap.
 *
 * @package Clesson\QrCode
 * @subpackage Constant
 */
final class QrFields
{
    /** URL input identifier. */
    public const URL = 'url';
    /** Output format input identifier. */
    public const FORMAT = 'format';
    /** Outer image dimensions input identifier. */
    public const SIZE = 'size';
    /** Foreground color input identifier. */
    public const FOREGROUND = 'foreground';
    /** Background color input identifier. */
    public const BACKGROUND = 'background';
    /** Error correction input identifier. */
    public const LEVEL = 'level';
    /** Logo upload input identifier. */
    public const LOGO = 'logo';
    /** Maximum UTF-8 payload bytes accepted before encoding. */
    public const MAX_URL_BYTES = 2048;
    /** Minimum outer image size in pixels. */
    public const MIN_SIZE = 256;
    /** Maximum outer image size in pixels. */
    public const MAX_SIZE = 2048;
    /** Maximum actual upload size in bytes. */
    public const MAX_LOGO_BYTES = 2097152;
    /** Maximum multipart body size, allowing bounded form and encoding overhead. */
    public const MAX_REQUEST_BYTES = self::MAX_LOGO_BYTES + 65536;
    /** Maximum upload width and height in pixels. */
    public const MAX_LOGO_DIMENSION = 2048;
    /** Minimum quiet zone measured in QR modules. */
    public const QUIET_MODULES = 4;
    /** Minimum module width in pixels. */
    public const MIN_MODULE_PIXELS = 2;
    /** Minimum relative-luminance contrast ratio. */
    public const MIN_CONTRAST = 4.5;
    /** Maximum logo side relative to the inner QR symbol. */
    public const LOGO_RATIO = 0.2;

    /** Returns translated form labels. */
    public static function options(): array
    {
        return [
            self::URL => _t(__CLASS__ . '.URL', 'URL'),
            self::FORMAT => _t(__CLASS__ . '.FORMAT', 'Download format'),
            self::SIZE => _t(__CLASS__ . '.SIZE', 'Image size (pixels)'),
            self::FOREGROUND => _t(__CLASS__ . '.FOREGROUND', 'Foreground color'),
            self::BACKGROUND => _t(__CLASS__ . '.BACKGROUND', 'Background color'),
            self::LEVEL => _t(__CLASS__ . '.LEVEL', 'Error correction'),
            self::LOGO => _t(__CLASS__ . '.LOGO', 'Logo (optional)'),
        ];
    }

    /** Returns a translated label for an input identifier. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }

    /** Returns the fixed default generator values. */
    public static function defaults(): array
    {
        return [
            self::URL => '',
            self::FORMAT => QrFormat::PNG,
            self::SIZE => 512,
            self::FOREGROUND => '#000000',
            self::BACKGROUND => '#ffffff',
            self::LEVEL => QrCorrection::MEDIUM,
        ];
    }

    /** Returns limits for frontend hints and client-side validation. */
    public static function limits(): array
    {
        return [
            'minSize' => self::MIN_SIZE,
            'maxSize' => self::MAX_SIZE,
            'maxUrlBytes' => self::MAX_URL_BYTES,
            'maxLogoBytes' => self::MAX_LOGO_BYTES,
            'maxLogoDimension' => self::MAX_LOGO_DIMENSION,
        ];
    }
}
