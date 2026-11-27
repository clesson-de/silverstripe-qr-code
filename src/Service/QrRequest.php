<?php

declare(strict_types=1);

namespace Clesson\QrCode\Service;

/**
 * Immutable, validated QR generation settings.
 *
 * @package Clesson\QrCode
 * @subpackage Service
 */
final readonly class QrRequest
{
    /** Stores settings after authoritative server-side validation. */
    public function __construct(
        public string $url,
        public string $format,
        public int $size,
        public string $foreground,
        public string $background,
        public string $level,
    ) {
    }
}
