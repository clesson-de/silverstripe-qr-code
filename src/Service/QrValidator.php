<?php

declare(strict_types=1);

namespace Clesson\QrCode\Service;

use Clesson\QrCode\Constant\QrCorrection;
use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Constant\QrFormat;
use Clesson\QrCode\Exception\QrInputException;

/**
 * Authoritative validation before any QR rendering or raster decoding.
 *
 * @package Clesson\QrCode
 * @subpackage Service
 */
final class QrValidator
{
    /** Builds immutable settings from untrusted multipart input. */
    public function validate(array $input): QrRequest
    {
        $foreground = $this->color($input, QrFields::FOREGROUND);
        $background = $this->color($input, QrFields::BACKGROUND);
        $this->contrast($foreground, $background);
        return new QrRequest(
            $this->validateUrl($this->text($input, QrFields::URL)),
            $this->choice($input, QrFields::FORMAT, QrFormat::options()),
            $this->size($input),
            $foreground,
            $background,
            $this->choice($input, QrFields::LEVEL, QrCorrection::options()),
        );
    }

    /** Accepts only string values, never arrays or coercible objects. */
    private function text(array $input, string $field): string
    {
        if (!isset($input[$field]) || !is_string($input[$field])) {
            throw new QrInputException($field, 'INPUT');
        }
        return $input[$field];
    }

    /** Restricts an identifier to a declared set of options. */
    private function choice(array $input, string $field, array $options): string
    {
        $value = $this->text($input, $field);
        if (!array_key_exists($value, $options)) {
            throw new QrInputException($field, 'INPUT');
        }
        return $value;
    }

    /** Requires an integer representation within the outer-size bounds. */
    private function size(array $input): int
    {
        $value = $this->text($input, QrFields::SIZE);
        if (!preg_match('/^[0-9]{3,4}$/D', $value)) {
            throw new QrInputException(QrFields::SIZE, 'SIZE');
        }
        $size = (int) $value;
        if ($size < QrFields::MIN_SIZE || $size > QrFields::MAX_SIZE) {
            throw new QrInputException(QrFields::SIZE, 'SIZE');
        }
        return $size;
    }

    /** Validates the URL without fetching or rewriting its payload. */
    public function validateUrl(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > QrFields::MAX_URL_BYTES || preg_match('/[\x00-\x20\x7f]/', $url)
            || preg_match('//u', $url) !== 1 || !$this->validUrl($url)) {
            throw new QrInputException(QrFields::URL, 'URL');
        }
        return $url;
    }

    /** Uses an ASCII validation host while preserving internationalized input. */
    private function validUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = idn_to_ascii($parts['host'], IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if ($host === false) {
            return false;
        }
        $authority = $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $validationUrl = preg_replace('~(?<=//)[^/?#]+~', $authority, $url, 1);
        $validationUrl = preg_replace_callback('/[^\x00-\x7f]+/', static fn (array $match): string => rawurlencode($match[0]), $validationUrl);
        return filter_var($validationUrl, FILTER_VALIDATE_URL) !== false;
    }

    /** Requires an opaque six-digit color. */
    private function color(array $input, string $field): string
    {
        $color = $this->text($input, $field);
        if (!preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
            throw new QrInputException($field, 'COLOR');
        }
        return strtolower($color);
    }

    /** Rejects inverted or low-contrast colors. */
    private function contrast(string $foreground, string $background): void
    {
        $dark = $this->luminance($foreground);
        $light = $this->luminance($background);
        if ($light <= $dark || ($light + 0.05) / ($dark + 0.05) < QrFields::MIN_CONTRAST) {
            throw new QrInputException(QrFields::FOREGROUND, 'CONTRAST');
        }
    }

    /** Computes standard sRGB relative luminance. */
    private function luminance(string $color): float
    {
        $channels = [];
        foreach ([1, 3, 5] as $offset) {
            $value = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }
        return $channels[0] * 0.2126 + $channels[1] * 0.7152 + $channels[2] * 0.0722;
    }
}
